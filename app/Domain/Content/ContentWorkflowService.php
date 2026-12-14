<?php
namespace App\Domain\Content;
use App\Models\Article;
use App\Models\ContentRevision;
use App\Models\Notice;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Shared content workflow (Phase 10).
 * draft -> submitted -> under_review -> approved -> published
 *                     \-> rejected / correction (back to author)
 * published/approved/draft -> archived.
 * No self-approve / self-publish except Super Admin.
 * Every create/edit/transition writes a content_revisions snapshot + audit.
 */
class ContentWorkflowService {
    public const TRANSITIONS = [
        'submit'       => ['from'=>['draft','correction','rejected'], 'to'=>'submitted'],
        'start_review' => ['from'=>['submitted'], 'to'=>'under_review'],
        'approve'      => ['from'=>['submitted','under_review'], 'to'=>'approved'],
        'reject'       => ['from'=>['submitted','under_review'], 'to'=>'rejected'],
        'correction'   => ['from'=>['submitted','under_review'], 'to'=>'correction'],
        'publish'      => ['from'=>['approved'], 'to'=>'published'],
        'unpublish'    => ['from'=>['published'], 'to'=>'draft'],
        'archive'      => ['from'=>['draft','approved','published','rejected'], 'to'=>'archived'],
        'restore'      => ['from'=>['archived'], 'to'=>'draft'],
    ];

    public function snapshot(Model $m): array {
        $data = $m->getAttributes();
        unset($data['file_path'], $data['attachment_path']); // never snapshot private paths
        return $data;
    }
    public function record(Model $m, string $action, ?User $actor, ?string $from=null, ?string $comment=null): void {
        ContentRevision::create([
            'content_type'=>$m->contentTypeKey(), 'content_id'=>$m->getKey(),
            'action'=>$action, 'status_from'=>$from, 'status_to'=>$m->status,
            'snapshot'=>$this->snapshot($m), 'comment'=>$comment, 'actor_id'=>$actor?->id,
        ]);
        app(AuditLogger::class)->log('content.'.$action, $actor, $m,
            $from ? ['status'=>$from] : null, ['status'=>$m->status]);
    }

    public function canEdit(User $u, Model $m): bool {
        if ($u->isSuperAdmin() || $u->can('content.publish') || $u->can('content.review')) return true;
        if (!$u->can('content.edit') && !$u->can('content.manage') && !$u->can('materials.manage')) return false;
        // Editors/teachers edit their own; central content managers edit all.
        return $m->contentAuthorId() === $u->id || $u->can('content.manage') && $u->isCentralAdmin()
            || ($u->hasRole('Academic Manager'));
    }
    public function canViewAdmin(User $u, Model $m): bool {
        return $this->canEdit($u,$m) || $u->can('content.view') && ($m->contentAuthorId()===$u->id || $u->can('content.review') || $u->isCentralAdmin() || $u->hasRole('Academic Manager'));
    }

    public function transition(User $actor, Model $m, string $action, ?string $comment=null, bool $notify=false): Model {
        $spec = self::TRANSITIONS[$action] ?? null;
        if (!$spec) throw ValidationException::withMessages(['action'=>'Unknown workflow action.']);
        if (!in_array($m->status, $spec['from'], true)) {
            throw ValidationException::withMessages(['action'=>"Cannot {$action} content in status {$m->status}."]);
        }
        $isAuthor = $m->contentAuthorId() === $actor->id;
        $super = $actor->isSuperAdmin();
        switch ($action) {
            case 'submit':
                if (!$super && !$isAuthor && !$this->canEdit($actor,$m)) abort(403,'Only the author can submit this content.');
                break;
            case 'start_review': case 'reject': case 'correction':
                if (!$super && !$actor->can('content.review') && !$actor->can('content.publish')) abort(403,'You cannot review content.');
                if (in_array($action,['reject','correction'],true) && trim((string)$comment)==='') {
                    throw ValidationException::withMessages(['comment'=>'A review comment is required.']);
                }
                break;
            case 'approve':
                if (!$super && !$actor->can('content.review') && !$actor->can('content.publish')) abort(403,'You cannot approve content.');
                if ($isAuthor && !$super) abort(403,'You cannot approve your own content.');
                break;
            case 'publish':
                if (!$super && !$actor->can('content.publish')) abort(403,'You cannot publish content.');
                if ($isAuthor && !$super) abort(403,'You cannot publish your own content.');
                break;
            case 'unpublish': case 'archive': case 'restore':
                if (!$super && !$actor->can('content.publish') && !$actor->can('content.manage')) abort(403,'You cannot change this content state.');
                break;
        }
        $from = $m->status;
        $m->status = $spec['to'];
        if (in_array($action,['start_review','approve','reject','correction','publish'],true)) {
            $m->reviewer_id = $actor->id;
            if ($comment !== null && trim($comment)!=='') $m->review_comment = $comment;
        }
        if ($action==='publish') {
            $m->published_at = now();
            $m->publish_at ??= now();
        }
        $m->save();
        $this->record($m, $action, $actor, $from, $comment);

        if ($action==='publish' && $m->isPubliclyVisible()) {
            if ($m instanceof Notice && $m->notify_on_publish) {
                app(NoticeDispatcher::class)->dispatch($m);
            } elseif ($m instanceof Article && $notify) {
                app(NoticeDispatcher::class)->dispatchArticle($m);
            }
        }
        return $m->fresh();
    }
}
