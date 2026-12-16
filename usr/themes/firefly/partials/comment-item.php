<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

// Let Typecho own traversal, moderation, author links, reply targets and pagination.
if (!function_exists('threadedComments')) {
    function threadedComments($comment,$options)
    {
        $extras = $options->ffExtras;
        $id = (int)$comment->coid;
        $item = $extras['items'][$id] ?? [];
        $avatar = $item['avatar'] ?? '';
        $picture = $item['picture'] ?? $options->ffDefaultAvatar;
        if (!$avatar && $picture==='' && !\Widget\Options::alloc()->commentsAvatar) $avatar='initial';
        $owner = $comment->authorId && $comment->authorId==$comment->ownerId;
        $approved = $comment->status==='approved';
        $replies = count(array_filter($comment->children,static fn($row)=>$row['status']==='approved'));
        $icon = static fn($name)=>\FireflyTheme\BannerIcons::render('mdi:'.$name);
?>
<li id="<?php $comment->theId(); ?>" class="comment-body <?= $comment->levels ? 'comment-child' : 'comment-parent' ?><?= $owner ? ' comment-by-author' : ($comment->authorId ? ' comment-by-user' : '') ?>">
<div class="comment-main">
    <div class="comment-author">
        <?php if ($avatar==='initial' || isset($extras['avatars'][$avatar])): ?>
        <span class="avatar comment-initial" aria-hidden="true"><?= ff_e($avatar==='initial' ? mb_substr(trim($comment->author),0,1) : $extras['avatars'][$avatar]) ?></span>
        <?php elseif ($picture!==''): ?>
        <img class="avatar" src="<?= ff_e($picture) ?>" alt="<?= ff_e($comment->author) ?>" width="48" height="48" loading="lazy" referrerpolicy="no-referrer"<?php if (isset($item['picture']) && $options->ffDefaultAvatar!==''): ?> data-fallback="<?= ff_e($options->ffDefaultAvatar) ?>"<?php endif; ?>>
        <?php else: $comment->gravatar($options->avatarSize,$options->defaultAvatar,$options->avatarHighRes); endif; ?>
        <cite class="fn"><?php $options->beforeAuthor(); $comment->author(); $options->afterAuthor(); ?></cite>
        <?php if ($owner): ?><small class="comment-owner"><?= ff_e(ff_t('commentOwner')) ?></small><?php endif; ?>
        <a class="comment-meta" href="<?= ff_e($comment->permalink) ?>"><time datetime="<?php $comment->date('c'); ?>"><?php $options->beforeDate(); $comment->date($options->dateFormat); $options->afterDate(); ?></time></a>
    </div>
    <div class="comment-tools">
        <?php if ($approved && $extras && $comment->type==='comment'): ?>
        <button type="button" data-comment-like="<?= $id ?>" aria-pressed="<?= empty($item['liked'])?'false':'true' ?>" title="<?= ff_e(ff_t('commentLike')) ?>">
            <?= $icon('thumb-up-outline') ?><span class="sr-only"><?= ff_e(ff_t('commentLike')) ?></span><span data-like-count><?= (int)($item['likes'] ?? 0) ?></span>
        </button>
        <?php endif; ?>
        <span class="comment-reply" title="<?= ff_e(ff_t('commentReply')) ?>"><?php
            $reply = $icon('comment-outline').'<span class="sr-only">'.$options->replyWord.'</span><span data-reply-count>'.$replies.'</span>';
            ob_start();
            $comment->reply($reply);
            $link = ob_get_clean();
            echo $link ?: ($replies ? $reply : '');
        ?></span>
    </div>
    <?php if (!$approved): ?><em class="comment-awaiting-moderation"><?php $options->commentStatus(); ?></em><?php endif; ?>
    <div class="comment-content"><?php $comment->content(); ?></div>
</div>
<?php if ($comment->children): ?><div class="comment-children"><?php $comment->threadedComments(); ?></div><?php endif; ?>
</li>
<?php
    }
}
