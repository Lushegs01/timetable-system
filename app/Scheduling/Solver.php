<?php
declare(strict_types=1);

namespace App\Scheduling;

/**
 * Constraint-satisfaction solver for weekly timetables.
 *
 * Model: one variable per required weekly session; a value is (day, start slot,
 * hall). Times are discretised on the term's slot grid; a session of d minutes
 * occupies ceil(d / slot) slots. Because every start lies on the grid, two
 * sessions' slot sets intersect exactly when their real half-open intervals
 * [start, end) intersect, so mixed durations (45/60/90/120 min) are handled
 * exactly and back-to-back sessions are allowed.
 *
 * Search: iterative depth-first search (no recursion) with
 *   - static domain filtering (window, break, capacity, room type, unavailability),
 *   - forward checking with per-value support counters, so a dead end is detected
 *     as soon as any unassigned session has no remaining value,
 *   - MRV variable ordering (fewest remaining values, ties by degree),
 *   - symmetry breaking between identical sessions of one requirement,
 *   - value ordering by estimated soft-constraint cost,
 *   - time / node budgets and cooperative cancellation.
 * If the search space is exhausted with complete domains the problem is proven
 * infeasible; a budget stop is reported as such and never as infeasibility.
 * After a solution is found a bounded local search moves single sessions to
 * strictly better (lower penalty) valid positions.
 */
final class Solver
{
    private Problem $p;
    private SolverOptions $o;
    private TermConfig $cfg;
    private QualityScorer $scorer;

    private int $D;
    private int $S;
    private int $H;
    private int $g;
    /** @var list<Hall> */
    private array $hallList = [];

    // per variable
    /** @var list<int> */ private array $vReq = [];
    /** @var list<int> */ private array $vIdx = [];
    /** @var list<int> */ private array $vN = [];
    /** @var list<list<int>> */ private array $vResNb = [];
    /** @var list<array<int,bool>> */ private array $vResNbSet = [];
    /** @var list<list<int>> */ private array $vSib = [];
    /** @var list<array<int,int>> */ private array $rem = [];
    /** @var list<int> */ private array $alive = [];
    /** @var list<int> */ private array $assigned = []; // value index or -1

    // per requirement (shared by its sibling variables)
    /** @var array<int,list<int>> */ private array $rT = [];     // value -> time index (day*S + slot)
    /** @var array<int,list<int>> */ private array $rH = [];     // value -> hall index
    /** @var array<int,array<int,list<int>>> */ private array $rByDay = [];
    /** @var array<int,array<int,list<int>>> */ private array $rBySlot = [];       // time index => value indices
    /** @var array<int,array<int,array<int,int>>> */ private array $rBySlotHall = []; // time index => hall => value index
    /** @var array<int,list<float>> */ private array $rCost = [];
    /** @var array<int,int> */ private array $rOffering = [];

    /** @var array<int,list<int>> */ private array $hallUsers = [];
    /** @var array<int,list<int>> */ private array $offeringVars = [];
    /** @var array<int,array<int,int>> */ private array $offeringDay = [];
    /** @var array<string,array<int,int>> */ private array $occ = []; // "l:ID"/"c:ID"/"h:IDX" => day => bitmask
    private bool $wipe = false;
    private int $wipedVar = -1;
    private bool $complete = true;
    /** @var list<float> dom/wdeg failure weights, learned across restarts */
    private array $weight = [];
    private int $rng = 12345;
    private float $noise = 0.0;
    public int $restarts = 0;

    public function __construct(Problem $p, ?SolverOptions $o = null)
    {
        $this->p = $p;
        $this->o = $o ?? new SolverOptions();
        $this->cfg = $p->config;
        $this->scorer = new QualityScorer($p);
    }

    public function solve(): SolverResult
    {
        $t0 = microtime(true);
        if ($this->cfg->errors()) {
            throw new \InvalidArgumentException('Invalid term configuration: ' . implode(' ', $this->cfg->errors()));
        }
        $this->build();
        $V = count($this->vReq);
        if ($V === 0) {
            return new SolverResult(SolverResult::SOLVED, [], [], 0, 0, true);
        }
        foreach ($this->alive as $v => $a) {
            if ($a === 0) {
                // Statically impossible session (pre-checks normally catch this first).
                return $this->finish(SolverResult::INFEASIBLE, 0, $t0, $this->assigned, '');
            }
        }

        $deadline = $t0 + $this->o->timeLimitSeconds;
        $nodes = 0;
        $depth = 0;
        $best = $this->assigned;
        $bestDepth = 0;
        $stack = []; // frames: [var, orderedValueIdx, pos, applied]
        $status = null;
        $reason = '';
        $this->weight = array_fill(0, $V, 1.0);
        // Restart cutoff (in failed assignments) grows geometrically, so later runs can
        // explore exhaustively; a run that empties its stack is therefore a complete search.
        $cutoff = max(100, 2 * $V);
        $runFails = 0;

        $next = $this->selectVar();
        $stack[] = [$next, $this->orderValues($next), 0, false];

        while (true) {
            $top = count($stack) - 1;
            if ($top < 0) {
                $status = $this->complete ? SolverResult::INFEASIBLE : SolverResult::NOT_FOUND_INCOMPLETE;
                break;
            }
            [$v, $vals, $pos, $applied] = $stack[$top];
            if ($applied) {
                $this->propagate($v, $vals[$pos - 1], -1);
                $this->assigned[$v] = -1;
                $depth--;
            }
            $descended = false;
            $n = count($vals);
            while ($pos < $n) {
                $idx = $vals[$pos++];
                if ($this->rem[$v][$idx] !== 0) {
                    continue;
                }
                $nodes++;
                if (($nodes & 127) === 0) {
                    if (microtime(true) > $deadline) {
                        $status = SolverResult::BUDGET_EXHAUSTED;
                        $reason = 'time limit of ' . $this->o->timeLimitSeconds . 's reached';
                        break 2;
                    }
                    if (($nodes & 255) === 0 && $this->o->shouldCancel && ($this->o->shouldCancel)()) {
                        $status = SolverResult::CANCELLED;
                        break 2;
                    }
                }
                if ($nodes > $this->o->nodeLimit) {
                    $status = SolverResult::BUDGET_EXHAUSTED;
                    $reason = 'search node limit of ' . $this->o->nodeLimit . ' reached';
                    break 2;
                }
                $this->assigned[$v] = $idx;
                $this->wipe = false;
                $this->propagate($v, $idx, +1);
                $depth++;
                if (!$this->wipe) {
                    $stack[$top] = [$v, $vals, $pos, true];
                    $descended = true;
                    break;
                }
                $this->propagate($v, $idx, -1);
                $this->assigned[$v] = -1;
                $depth--;
                // dom/wdeg: sessions involved in dead ends are branched on earlier next time.
                $this->weight[$this->wipedVar] += 1.0;
                $this->weight[$v] += 0.5;
                $runFails++;
            }
            if (!$descended) {
                array_pop($stack);
                if ($runFails > $cutoff && $stack) {
                    // Restart: unwind everything, keep learned weights, perturb value order.
                    while ($stack) {
                        [$fv, $fvals, $fpos, $fapplied] = array_pop($stack);
                        if ($fapplied) {
                            $this->propagate($fv, $fvals[$fpos - 1], -1);
                            $this->assigned[$fv] = -1;
                            $depth--;
                        }
                    }
                    $this->restarts++;
                    $runFails = 0;
                    $cutoff = (int) ($cutoff * 1.5);
                    $this->noise = 0.6;
                    $next = $this->selectVar();
                    $stack[] = [$next, $this->orderValues($next), 0, false];
                }
                continue;
            }
            if ($depth > $bestDepth) {
                $bestDepth = $depth;
                $best = $this->assigned;
            }
            if ($depth === $V) {
                $status = SolverResult::SOLVED;
                break;
            }
            $next = $this->selectVar();
            $stack[] = [$next, $this->orderValues($next), 0, false];
        }

        if ($status === SolverResult::SOLVED) {
            $assignment = $this->assigned;
            $improvement = $this->improve($assignment);
            $res = $this->finish($status, $nodes, $t0, $assignment, $reason);
            return new SolverResult($res->status, $res->placements, [], $nodes, $res->elapsedMs, $this->complete, $reason, $improvement);
        }
        return $this->finish($status, $nodes, $t0, $best, $reason);
    }

    // ------------------------------------------------------------------ model building

    private function build(): void
    {
        $cfg = $this->cfg;
        $this->D = count($cfg->days);
        $this->S = $cfg->slotsPerDay();
        $this->g = $cfg->slotMinutes;
        $halls = array_values(array_filter($this->p->halls, static fn(Hall $h) => $h->active));
        usort($halls, static fn(Hall $a, Hall $b) => [$a->capacity, $a->id] <=> [$b->capacity, $b->id]);
        $this->hallList = $halls;
        $this->H = max(1, count($halls));

        $reqs = $this->p->requirements;
        ksort($reqs);
        $timesTotal = 0;
        $reqTimes = [];
        $reqHalls = [];
        foreach ($reqs as $rid => $r) {
            [$reqTimes[$rid], $reqHalls[$rid]] = $this->staticOptions($r);
            $timesTotal += $r->sessionsPerWeek * count($reqTimes[$rid]) * max(1, count($reqHalls[$rid]));
        }
        // Memory guard: if the full domain is too large keep only the best-fitting halls per
        // session. The search is then no longer exhaustive, so failure is not a proof.
        $hallCap = PHP_INT_MAX;
        if ($timesTotal > $this->o->maxDomainValues) {
            $perTime = 0;
            foreach ($reqs as $rid => $r) {
                $perTime += $r->sessionsPerWeek * count($reqTimes[$rid]);
            }
            $hallCap = max(1, intdiv($this->o->maxDomainValues, max(1, $perTime)));
            $this->complete = false;
        }

        $resVars = [];
        foreach ($reqs as $rid => $r) {
            $hallIdx = $reqHalls[$rid];
            if (count($hallIdx) > $hallCap) {
                $hallIdx = array_slice($hallIdx, 0, $hallCap); // halls are sorted by capacity: best fit first
            }
            $T = [];
            $Hs = [];
            $byDay = [];
            $bySlot = [];
            $bySlotHall = [];
            $cost = [];
            foreach ($reqTimes[$rid] as $t) {
                $day = intdiv($t, $this->S);
                $slot = $t % $this->S;
                $start = $cfg->dayStart + $slot * $this->g;
                foreach ($hallIdx as $h) {
                    $hall = $this->hallList[$h];
                    if ($this->blocked('hall', $hall->id, $cfg->days[$day], $start, $start + $r->durationMinutes)) {
                        continue;
                    }
                    $i = count($T);
                    $T[] = $t;
                    $Hs[] = $h;
                    $byDay[$day][] = $i;
                    $bySlot[$t][] = $i;
                    $bySlotHall[$t][$h] = $i;
                    $cost[] = $this->scorer->sessionPenalty($r, $cfg->days[$day], $start, $start + $r->durationMinutes, $hall);
                }
            }
            $this->rT[$rid] = $T;
            $this->rH[$rid] = $Hs;
            $this->rByDay[$rid] = $byDay;
            $this->rBySlot[$rid] = $bySlot;
            $this->rBySlotHall[$rid] = $bySlotHall;
            $this->rCost[$rid] = $cost;
            $this->rOffering[$rid] = $r->offeringId;

            $sibs = [];
            for ($k = 0; $k < $r->sessionsPerWeek; $k++) {
                $v = count($this->vReq);
                $this->vReq[] = $rid;
                $this->vIdx[] = $k;
                $this->vN[] = (int) ceil($r->durationMinutes / $this->g);
                $this->rem[] = array_fill(0, count($T), 0);
                $this->alive[] = count($T);
                $this->assigned[] = -1;
                $sibs[] = $v;
                $this->offeringVars[$r->offeringId][] = $v;
                foreach ($r->lecturerIds as $l) {
                    $resVars['l:' . $l][] = $v;
                }
                foreach ($r->cohortIds as $c) {
                    $resVars['c:' . $c][] = $v;
                }
                foreach (array_unique($Hs) as $h) {
                    $this->hallUsers[$h][] = $v;
                }
            }
            foreach ($sibs as $v) {
                $this->vSib[$v] = $sibs;
            }
        }
        $V = count($this->vReq);
        for ($v = 0; $v < $V; $v++) {
            $this->vResNbSet[$v] = [];
        }
        foreach ($resVars as $vars) {
            foreach ($vars as $a) {
                foreach ($vars as $b) {
                    if ($a !== $b) {
                        $this->vResNbSet[$a][$b] = true;
                    }
                }
            }
        }
        for ($v = 0; $v < $V; $v++) {
            $this->vResNb[$v] = array_keys($this->vResNbSet[$v]);
        }
    }

    /**
     * Statically valid start times (as day*S+slot) and candidate hall indices for a requirement.
     * @return array{0:list<int>,1:list<int>}
     */
    private function staticOptions(Requirement $r): array
    {
        $cfg = $this->cfg;
        $halls = [];
        foreach ($this->hallList as $i => $h) {
            if ($h->capacity >= $r->attendance && ($r->roomType === null || $r->roomType === $h->roomType)) {
                $halls[] = $i;
            }
        }
        $times = [];
        if (!$halls || !$r->lecturerIds || !$r->cohortIds) {
            return [[], $halls];
        }
        foreach ($cfg->days as $d => $day) {
            for ($s = 0; $s < $this->S; $s++) {
                $start = $cfg->dayStart + $s * $this->g;
                $end = $start + $r->durationMinutes;
                if (!$cfg->fitsWindow($start, $end)) {
                    continue;
                }
                foreach ($r->lecturerIds as $l) {
                    if ($this->blocked('lecturer', $l, $day, $start, $end)) {
                        continue 2;
                    }
                }
                foreach ($r->cohortIds as $c) {
                    if ($this->blocked('cohort', $c, $day, $start, $end)) {
                        continue 2;
                    }
                }
                $times[] = $d * $this->S + $s;
            }
        }
        return [$times, $halls];
    }

    /** @var array<string,list<AvailabilityBlock>> */
    private array $blockCache = [];

    private function blocked(string $type, int $id, string $day, int $start, int $end): bool
    {
        $key = $type . ':' . $id;
        $this->blockCache[$key] ??= $this->p->blocksFor($type, $id, AvailabilityBlock::UNAVAILABLE);
        foreach ($this->blockCache[$key] as $b) {
            if ($b->overlaps($day, $start, $end)) {
                return true;
            }
        }
        return false;
    }

    // ------------------------------------------------------------------ search primitives

    private function hit(int $u, int $i, int $sign): void
    {
        if ($sign > 0) {
            if ($this->rem[$u][$i]++ === 0 && --$this->alive[$u] === 0 && !$this->wipe) {
                $this->wipe = true;
                $this->wipedVar = $u;
            }
        } elseif (--$this->rem[$u][$i] === 0) {
            $this->alive[$u]++;
        }
    }

    /**
     * Apply (+1) or retract (-1) the consequences of assigning value $idx to $v.
     * Retraction performs exactly the same visits as application, so the support
     * counters are restored without a trail.
     */
    private function propagate(int $v, int $idx, int $sign): void
    {
        $rid = $this->vReq[$v];
        $t = $this->rT[$rid][$idx];
        $h = $this->rH[$rid][$idx];
        $day = intdiv($t, $this->S);
        $s = $t - $day * $this->S;
        $n = $this->vN[$v];
        $e = $s + $n;
        $mask = ((1 << $n) - 1) << $s;
        $r = $this->p->requirements[$rid];

        // occupancy masks (used for value ordering and local search)
        foreach ($r->lecturerIds as $l) {
            $k = 'l:' . $l;
            $this->occ[$k][$day] = ($this->occ[$k][$day] ?? 0) ^ $mask;
        }
        foreach ($r->cohortIds as $c) {
            $k = 'c:' . $c;
            $this->occ[$k][$day] = ($this->occ[$k][$day] ?? 0) ^ $mask;
        }

        // 1. sessions sharing a lecturer or cohort: same-day overlapping values die.
        //    A value of u starting at slot su overlaps [s, e) iff s - nu < su < e.
        $base = $day * $this->S;
        foreach ($this->vResNb[$v] as $u) {
            if ($this->assigned[$u] !== -1) {
                continue;
            }
            $bySlot = $this->rBySlot[$this->vReq[$u]];
            $from = max(0, $s - $this->vN[$u] + 1);
            for ($su = $from; $su < $e; $su++) {
                foreach ($bySlot[$base + $su] ?? [] as $i) {
                    $this->hit($u, $i, $sign);
                }
            }
        }
        // 2. sessions that could use the same hall at an overlapping time
        $nbSet = $this->vResNbSet[$v];
        foreach ($this->hallUsers[$h] ?? [] as $u) {
            if ($u === $v || isset($nbSet[$u]) || $this->assigned[$u] !== -1) {
                continue;
            }
            $bySlotHall = $this->rBySlotHall[$this->vReq[$u]];
            $from = max(0, $s - $this->vN[$u] + 1);
            for ($su = $from; $su < $e; $su++) {
                if (isset($bySlotHall[$base + $su][$h])) {
                    $this->hit($u, $bySlotHall[$base + $su][$h], $sign);
                }
            }
        }
        // 3. symmetry breaking: identical sessions are placed in increasing time order
        $myK = $this->vIdx[$v];
        foreach ($this->vSib[$v] as $u) {
            if ($u === $v || $this->assigned[$u] !== -1) {
                continue;
            }
            $later = $this->vIdx[$u] > $myK;
            foreach ($this->rT[$rid] as $i => $tu) {
                if ($later ? $tu <= $t : $tu >= $t) {
                    $this->hit($u, $i, $sign);
                }
            }
        }
        // 4. institutional limit on sessions of one course per day
        $max = $this->cfg->maxCourseSessionsPerDay;
        if ($max > 0) {
            $off = $this->rOffering[$rid];
            if ($sign > 0) {
                $this->offeringDay[$off][$day] = ($this->offeringDay[$off][$day] ?? 0) + 1;
            }
            if (($this->offeringDay[$off][$day] ?? 0) === $max) {
                foreach ($this->offeringVars[$off] as $u) {
                    if ($u === $v || $this->assigned[$u] !== -1) {
                        continue;
                    }
                    foreach ($this->rByDay[$this->vReq[$u]][$day] ?? [] as $i) {
                        $this->hit($u, $i, $sign);
                    }
                }
            }
            if ($sign < 0) {
                $this->offeringDay[$off][$day]--;
            }
        }
    }

    private function selectVar(): int
    {
        // dom/wdeg: smallest (remaining values / learned failure weight); a session
        // with a single remaining value is always taken first.
        $best = -1;
        $bestScore = INF;
        $bestDeg = -1;
        foreach ($this->assigned as $v => $a) {
            if ($a !== -1) {
                continue;
            }
            $al = $this->alive[$v];
            if ($al <= 1) {
                return $v;
            }
            $score = $al / $this->weight[$v];
            $deg = count($this->vResNb[$v]);
            if ($score < $bestScore || ($score === $bestScore && $deg > $bestDeg)) {
                $best = $v;
                $bestScore = $score;
                $bestDeg = $deg;
            }
        }
        return $best;
    }

    /** @return list<int> alive value indices, cheapest (soft cost) first */
    private function orderValues(int $v): array
    {
        $rid = $this->vReq[$v];
        $r = $this->p->requirements[$rid];
        $rem = $this->rem[$v];
        $T = $this->rT[$rid];
        $cost = $this->rCost[$rid];
        $n = $this->vN[$v];
        $keys = [];
        foreach ($r->lecturerIds as $l) {
            $keys[] = 'l:' . $l;
        }
        foreach ($r->cohortIds as $c) {
            $keys[] = 'c:' . $c;
        }
        $scored = [];
        foreach ($rem as $i => $cnt) {
            if ($cnt !== 0) {
                continue;
            }
            $t = $T[$i];
            $day = intdiv($t, $this->S);
            $s = $t - $day * $this->S;
            $c = $cost[$i];
            // Prefer slots adjacent to the resource's existing sessions that day (fewer gaps),
            // and penalise opening a gap on an already-used day.
            foreach ($keys as $k) {
                $occ = $this->occ[$k][$day] ?? 0;
                if ($occ !== 0) {
                    $adj = ($s > 0 && ($occ >> ($s - 1)) & 1) || (($occ >> ($s + $n)) & 1);
                    $c += $adj ? -0.5 : 0.4;
                }
            }
            if ($this->noise > 0) {
                $this->rng = ($this->rng * 1103515245 + 12345) & 0x7fffffff;
                $c += $this->noise * ($this->rng / 0x7fffffff);
            }
            $scored[$i] = $c;
        }
        asort($scored, SORT_NUMERIC);
        return array_keys($scored);
    }

    // ------------------------------------------------------------------ local improvement

    /**
     * Hill climbing on a complete valid assignment: repeatedly move one session to
     * the valid position that lowers the total penalty the most. Hard constraints
     * are re-checked directly against occupancy masks for every candidate move.
     *
     * @param list<int> $assignment value index per variable (modified in place)
     */
    private function improve(array &$assignment): array
    {
        $budget = $this->o->improvementSeconds;
        $before = $this->scorer->score($this->toPlacements($assignment))['penalty'];
        if ($budget <= 0) {
            return ['penalty_before' => $before, 'penalty_after' => $before, 'moves' => 0];
        }
        $deadline = microtime(true) + $budget;
        $V = count($assignment);

        // occupancy from scratch (no symmetry ordering needed for validity)
        $occ = [];
        $hallOcc = [];
        $offDay = [];
        $resItems = []; // resource key => var => item
        for ($v = 0; $v < $V; $v++) {
            $this->placeInto($v, $assignment[$v], +1, $occ, $hallOcc, $offDay, $resItems);
        }
        $moves = 0;
        $improved = true;
        while ($improved && microtime(true) < $deadline) {
            $improved = false;
            for ($v = 0; $v < $V && microtime(true) < $deadline; $v++) {
                $rid = $this->vReq[$v];
                $r = $this->p->requirements[$rid];
                $cur = $assignment[$v];
                $keys = $this->resKeys($r);
                $curLocal = $this->localPenalty($v, $keys, $resItems);
                $this->placeInto($v, $cur, -1, $occ, $hallOcc, $offDay, $resItems);
                $bestIdx = $cur;
                $bestDelta = -1e-6;
                $n = $this->vN[$v];
                foreach ($this->rT[$rid] as $i => $t) {
                    if ($i === $cur) {
                        continue;
                    }
                    $day = intdiv($t, $this->S);
                    $mask = ((1 << $n) - 1) << ($t - $day * $this->S);
                    $h = $this->rH[$rid][$i];
                    if ((($hallOcc[$h][$day] ?? 0) & $mask) !== 0) {
                        continue;
                    }
                    foreach ($keys as $k) {
                        if ((($occ[$k][$day] ?? 0) & $mask) !== 0) {
                            continue 2;
                        }
                    }
                    $max = $this->cfg->maxCourseSessionsPerDay;
                    if ($max > 0 && ($offDay[$r->offeringId][$day] ?? 0) >= $max) {
                        continue;
                    }
                    $this->placeInto($v, $i, +1, $occ, $hallOcc, $offDay, $resItems);
                    $delta = $this->localPenalty($v, $keys, $resItems) - $curLocal;
                    $this->placeInto($v, $i, -1, $occ, $hallOcc, $offDay, $resItems);
                    if ($delta < $bestDelta) {
                        $bestDelta = $delta;
                        $bestIdx = $i;
                    }
                }
                $this->placeInto($v, $bestIdx, +1, $occ, $hallOcc, $offDay, $resItems);
                if ($bestIdx !== $cur) {
                    $assignment[$v] = $bestIdx;
                    $moves++;
                    $improved = true;
                }
            }
        }
        $after = $this->scorer->score($this->toPlacements($assignment))['penalty'];
        return ['penalty_before' => $before, 'penalty_after' => $after, 'moves' => $moves];
    }

    /** @return list<string> */
    private function resKeys(Requirement $r): array
    {
        $k = [];
        foreach ($r->lecturerIds as $l) {
            $k[] = 'l:' . $l;
        }
        foreach ($r->cohortIds as $c) {
            $k[] = 'c:' . $c;
        }
        return $k;
    }

    private function placeInto(int $v, int $i, int $sign, array &$occ, array &$hallOcc, array &$offDay, array &$resItems): void
    {
        $rid = $this->vReq[$v];
        $r = $this->p->requirements[$rid];
        $t = $this->rT[$rid][$i];
        $h = $this->rH[$rid][$i];
        $day = intdiv($t, $this->S);
        $slot = $t - $day * $this->S;
        $mask = ((1 << $this->vN[$v]) - 1) << $slot;
        $start = $this->cfg->dayStart + $slot * $this->g;
        $item = [$this->cfg->days[$day], $start, $start + $r->durationMinutes, $this->hallList[$h]->campus, $h];
        $hallOcc[$h][$day] = ($hallOcc[$h][$day] ?? 0) ^ $mask;
        $offDay[$r->offeringId][$day] = ($offDay[$r->offeringId][$day] ?? 0) + $sign;
        foreach ($this->resKeys($r) as $k) {
            $occ[$k][$day] = ($occ[$k][$day] ?? 0) ^ $mask;
            if ($sign > 0) {
                $resItems[$k][$v] = $item;
            } else {
                unset($resItems[$k][$v]);
            }
        }
        $resItems['_self'][$v] = $sign > 0 ? $item : null;
    }

    private function localPenalty(int $v, array $keys, array $resItems): float
    {
        $sum = 0.0;
        foreach ($keys as $k) {
            $sum += $this->scorer->resourcePenalty(array_values($resItems[$k] ?? []), $k[0] === 'l');
        }
        $item = $resItems['_self'][$v] ?? null;
        if ($item) {
            $sum += $this->scorer->sessionPenalty($this->p->requirements[$this->vReq[$v]], $item[0], $item[1], $item[2], $this->hallList[$item[4]]);
        }
        return $sum;
    }

    // ------------------------------------------------------------------ results

    /** @param list<int> $assignment @return list<Placement> */
    private function toPlacements(array $assignment): array
    {
        $out = [];
        foreach ($assignment as $v => $i) {
            if ($i === -1) {
                continue;
            }
            $rid = $this->vReq[$v];
            $t = $this->rT[$rid][$i];
            $day = intdiv($t, $this->S);
            $start = $this->cfg->dayStart + ($t - $day * $this->S) * $this->g;
            $out[] = new Placement($rid, $this->vIdx[$v], $this->cfg->days[$day], $start,
                $start + $this->p->requirements[$rid]->durationMinutes, $this->hallList[$this->rH[$rid][$i]]->id);
        }
        return $out;
    }

    /** @param list<int> $assignment */
    private function finish(string $status, int $nodes, float $t0, array $assignment, string $reason): SolverResult
    {
        $placements = $this->toPlacements($assignment);
        $unplaced = $status === SolverResult::SOLVED ? [] : $this->explainUnplaced($assignment, $placements);
        return new SolverResult($status, $placements, $unplaced, $nodes, (int) round((microtime(true) - $t0) * 1000), $this->complete, $reason);
    }

    /**
     * For each session missing from the best partial assignment, count why each of
     * its statically valid positions is unusable given the sessions that were placed.
     *
     * @param list<int> $assignment
     * @param list<Placement> $placements
     */
    private function explainUnplaced(array $assignment, array $placements): array
    {
        $busy = ['l' => [], 'c' => [], 'h' => []];
        $offDay = [];
        foreach ($placements as $pl) {
            $r = $this->p->requirements[$pl->requirementId];
            foreach ($r->lecturerIds as $l) {
                $busy['l'][$l][] = [$pl->day, $pl->start, $pl->end];
            }
            foreach ($r->cohortIds as $c) {
                $busy['c'][$c][] = [$pl->day, $pl->start, $pl->end];
            }
            $busy['h'][$pl->hallId][] = [$pl->day, $pl->start, $pl->end];
            $offDay[$r->offeringId][$pl->day] = ($offDay[$r->offeringId][$pl->day] ?? 0) + 1;
        }
        $overl = static function (array $list, string $day, int $s, int $e): bool {
            foreach ($list as [$d, $a, $b]) {
                if ($d === $day && $s < $b && $a < $e) {
                    return true;
                }
            }
            return false;
        };
        $out = [];
        foreach ($assignment as $v => $i) {
            if ($i !== -1) {
                continue;
            }
            $rid = $this->vReq[$v];
            $r = $this->p->requirements[$rid];
            $reasons = ['lecturer_busy' => 0, 'cohort_busy' => 0, 'hall_busy' => 0, 'daily_course_limit' => 0];
            $blockers = [];
            $timeVerdict = [];
            foreach ($this->rT[$rid] as $k => $t) {
                $day = intdiv($t, $this->S);
                $dayName = $this->cfg->days[$day];
                $start = $this->cfg->dayStart + ($t - $day * $this->S) * $this->g;
                $end = $start + $r->durationMinutes;
                if (!array_key_exists($t, $timeVerdict)) {
                    $verdict = null;
                    foreach ($r->lecturerIds as $l) {
                        if ($verdict === null && $overl($busy['l'][$l] ?? [], $dayName, $start, $end)) {
                            $verdict = 'lecturer_busy';
                            $blockers['lecturer'][$l] = $this->p->lecturers[$l] ?? "#$l";
                        }
                    }
                    foreach ($r->cohortIds as $c) {
                        if ($verdict === null && $overl($busy['c'][$c] ?? [], $dayName, $start, $end)) {
                            $verdict = 'cohort_busy';
                            $blockers['cohort'][$c] = $this->p->cohorts[$c]['name'] ?? "#$c";
                        }
                    }
                    $max = $this->cfg->maxCourseSessionsPerDay;
                    if ($verdict === null && $max > 0 && ($offDay[$r->offeringId][$dayName] ?? 0) >= $max) {
                        $verdict = 'daily_course_limit';
                    }
                    $timeVerdict[$t] = $verdict;
                    if ($verdict !== null) {
                        $reasons[$verdict]++; // counted once per start time
                    }
                }
                if ($timeVerdict[$t] !== null) {
                    continue;
                }
                $hallId = $this->hallList[$this->rH[$rid][$k]]->id;
                if ($overl($busy['h'][$hallId] ?? [], $dayName, $start, $end)) {
                    $reasons['hall_busy']++; // counted per (time, hall)
                }
            }
            $out[] = [
                'requirement_id' => $rid, 'session_index' => $this->vIdx[$v], 'course' => $r->courseCode,
                'session_type' => $r->sessionType, 'static_positions' => count($this->rT[$rid]),
                'blocked_by' => array_filter($reasons), 'blocking_resources' => array_map(static fn($a) => array_values($a), $blockers),
            ];
        }
        return $out;
    }
}
