<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Repositories\TermRepository;
use App\Repositories\TimetableRepository;
use App\Scheduling\Days;
use App\Support\Database;
use App\Support\HttpException;
use App\Support\TermContext;

/**
 * Resolves which timetable version and which filters a request may see. Shared by
 * the viewer and the exports so both enforce exactly the same access rules:
 * anyone allowed to view sees the PUBLISHED version; drafts need timetable.view_drafts.
 */
final class TimetableSelection
{
    public ?array $term = null;
    public ?array $generation = null;
    public bool $isPublished = false;
    public array $filters = [];
    public bool $mine = false;
    public ?string $notice = null;

    public static function fromRequest(Database $db, array $q): self
    {
        $s = new self();
        $repo = new TimetableRepository($db);
        if (($gid = int_param($q, 'generation')) !== null) {
            $gen = $repo->findGeneration($gid) ?? throw new HttpException(404, 'Timetable version not found.');
            $s->term = (new TermRepository($db))->findWithYear((int) $gen['term_id']);
            $published = $repo->publishedGenerationId((int) $gen['term_id']);
            if ($published !== (int) $gen['id'] && !Auth::can('timetable.view_drafts')) {
                throw new HttpException(403, 'Only staff can view unpublished timetable versions.');
            }
            if ($gen['status'] !== 'succeeded') {
                throw new HttpException(404, 'That version has no timetable to show.');
            }
            $s->generation = $gen;
            $s->isPublished = $published === (int) $gen['id'];
        } else {
            $s->term = TermContext::current();
            if ($s->term) {
                $published = $repo->publishedGenerationId((int) $s->term['id']);
                if ($published) {
                    $s->generation = $repo->findGeneration($published);
                    $s->isPublished = true;
                } elseif (Auth::can('timetable.view_drafts') && ($latest = $repo->latestSucceededId((int) $s->term['id']))) {
                    $s->generation = $repo->findGeneration($latest);
                    $s->notice = 'Nothing is published for this term yet. Showing the latest draft (version #' . $latest . ').';
                }
            }
        }

        foreach (['lecturer_id', 'cohort_id', 'hall_id', 'course_id'] as $k) {
            if (($v = int_param($q, $k)) !== null) {
                $s->filters[$k] = $v;
            }
        }
        $day = str_param($q, 'day');
        if (in_array($day, Days::ALL, true)) {
            $s->filters['day'] = $day;
        }
        // A lecturer linked to a lecturer record sees their own schedule by default.
        $user = Auth::user();
        if (!$s->filters && !isset($q['all']) && $user && !empty($user['lecturer_id'])) {
            $s->filters['lecturer_id'] = (int) $user['lecturer_id'];
            $s->mine = true;
        }
        return $s;
    }

    public function entries(Database $db): array
    {
        return $this->generation ? (new TimetableRepository($db))->entries((int) $this->generation['id'], $this->filters) : [];
    }

    /** Query parameters that reproduce this selection (for links, exports). */
    public function query(array $extra = []): array
    {
        $q = $this->filters;
        if ($this->generation && !$this->isPublished) {
            $q['generation'] = (int) $this->generation['id'];
        } elseif ($this->term) {
            $q['term'] = (int) $this->term['id'];
        }
        return $q + $extra;
    }
}
