<?php
if (!defined('__TYPECHO_ROOT_DIR__') || $this->hidden) return;
$this->comments()->to($comments);
\FireflyTheme\SiteChrome::$commentsAvailable = $comments->have() || $this->allow('comment');
if ($this->is('page') && $this->template==='guestbook.php' && !\FireflyTheme\SiteChrome::$commentsAvailable): ?>
<section id="comments" class="card-base guestbook-closed la-block" tabindex="-1" data-clarity-mask="true">
    <span class="guestbook-closed-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg></span>
    <p><?= ff_e(ff_t('commentsClosed')) ?></p>
</section>
<?php
    return;
endif;
require_once __DIR__.'/partials/comment-item.php';
$loadExtras = ff_capabilities()['commentExtras'] ?? null;
$extras = $loadExtras && \FireflyTheme\Cover::published($this)
    ? $loadExtras((int)$this->cid) : [];
$defaultAvatar = ff_url(ff_opt('ffCommentAvatar'));
$partialComments = \FireflyTheme\PageNavigation::enabled($this);
$commentToken = $partialComments && $this->allow('comment') && $this->options->commentsAntiSpam
    ? \Widget\Security::alloc()->getToken(\Typecho\Request::getInstance()->getRequestUrl()) : '';
?>
<section id="comments" class="card-base comments la-block"
    <?php if ($extras): ?>data-like-url="<?= ff_e($extras['url']) ?>" data-like-token="<?= ff_e($extras['token']) ?>" data-like-error="<?= ff_e(ff_t('commentLikeFailed')) ?>"<?php endif; ?> data-cid="<?= (int)$this->cid ?>" tabindex="-1" data-clarity-mask="true"<?= $partialComments ? ' data-ff-comment-core' : '' ?>>
<div class="comment-notice" role="status" aria-live="polite"></div>
<h2><?= ff_e(ff_t('commentSection')) ?> <small><?= (int) $this->commentsNum ?></small></h2>
<?php if ($this->allow('comment')): ?>
<div id="<?= ff_e($this->respondId) ?>" class="respond">
<div class="cancel-comment-reply"><?php $comments->cancelReply(ff_e(ff_t('commentCancelReply'))); ?></div>
<form method="post" action="<?= ff_e($this->commentUrl) ?>" id="comment-form"
      <?php if ($commentToken!==''): ?>data-ff-comment-token="<?= ff_e($commentToken) ?>"<?php endif; ?>
      data-ajax="<?= ff_e(ff_opt('ffAjaxComments','on')) ?>" data-anti="<?= (int)$this->options->commentsAntiSpam ?>"
      data-author="<?= ff_e($this->user->hasLogin() ? $this->user->screenName : '') ?>"
      data-token="<?= ff_e(ff_t('commentVerify')) ?>"
      data-error="<?= ff_e(ff_t('commentUnconfirmed')) ?>">
<div class="comment-identity">
<?php if ($extras): ?>
<div data-picker="avatar" data-default-avatar="<?= ff_e($defaultAvatar) ?>" hidden>
<input type="hidden" name="ff_avatar" value="">
<button class="avatar-toggle" type="button" data-picker-toggle aria-expanded="false" aria-label="<?= ff_e(ff_t('commentAvatar')) ?>" title="<?= ff_e(ff_t('commentAvatar')) ?>"><?= \FireflyTheme\BannerIcons::render('mdi:account-outline') ?></button>
<div class="comment-panel avatar-panel" hidden>
<button type="button" data-avatar=""><?php if ($defaultAvatar): ?><img src="<?= ff_e($defaultAvatar) ?>" loading="lazy" width="24" height="24" alt="" referrerpolicy="no-referrer"><?php endif; ?><?= ff_e(ff_t('commentDefault')) ?></button>
<button type="button" data-avatar="initial"><?= ff_e(ff_t('commentInitial')) ?></button>
<?php if (!empty($extras['pictures']) && \FireflyTheme\CommentAvatars::enabled()): ?>
<div class="avatar-batch">
    <span data-batch-label aria-live="polite"><?= ff_e(ff_t('commentRandom')) ?></span>
    <button type="button" data-avatar-refresh data-label="<?= ff_e(ff_t('commentRefresh')) ?>"><?= ff_e(ff_t('commentRefresh')) ?></button>
</div>
<div class="avatar-pictures" data-pictures
     data-count="<?= \FireflyTheme\CommentAvatars::value('ffCommentAvatarCount') ?>"
     data-width="<?= \FireflyTheme\CommentAvatars::value('ffCommentAvatarSize') ?>"
     data-cooldown="<?= \FireflyTheme\CommentAvatars::value('ffCommentAvatarCooldown') ?>"
     data-loading="<?= ff_e(ff_t('commentLoading')) ?>" data-error="<?= ff_e(ff_t('commentUnavailable')) ?>" data-label="<?= ff_e(ff_t('commentRandom')) ?>"></div>
<?php endif; ?>
</div>
</div>
<?php elseif ($defaultAvatar): ?>
<img class="avatar-toggle" src="<?= ff_e($defaultAvatar) ?>" alt="" width="48" height="48" referrerpolicy="no-referrer">
<?php endif; ?>
<?php if ($this->user->hasLogin()): ?>
<p><a href="<?= ff_e($this->options->profileUrl) ?>"><?= ff_e($this->user->screenName) ?></a> · <a href="<?= ff_e($this->options->logoutUrl) ?>"><?= ff_e(ff_t('commentSignOut')) ?></a></p>
<?php else: ?>
<div class="identity">
<label><?= ff_e(ff_t('commentName')) ?><input placeholder="<?= ff_e(ff_t('commentRequired')) ?>" id="author" name="author" required autocomplete="name" value="<?php $this->remember('author'); ?>"></label>
<label><?= ff_e(ff_t('commentEmail')) ?><input placeholder="<?= ff_e(ff_t($this->options->commentsRequireMail ? 'commentRequired' : 'commentOptional')) ?>" id="mail" name="mail" type="email" autocomplete="email" <?= $this->options->commentsRequireMail ? 'required' : '' ?> value="<?php $this->remember('mail'); ?>"></label>
<label><?= ff_e(ff_t('commentWebsite')) ?><input placeholder="<?= ff_e(ff_t($this->options->commentsRequireUrl ? 'commentRequired' : 'commentOptional')) ?>" id="url" name="url" type="url" autocomplete="url" <?= $this->options->commentsRequireUrl ? 'required' : '' ?> value="<?php $this->remember('url'); ?>"></label></div>
<?php endif; ?>
</div>
<label class="sr-only" for="textarea"><?= ff_e(ff_t('commentText')) ?></label>
<div class="comment-compose">
<textarea rows="4" name="text" id="textarea" required placeholder="<?= ff_e(ff_t('commentHint')) ?>"></textarea>
<div class="comment-preview" data-comment-preview hidden></div>
<span class="comment-length" hidden></span>
</div>
<?php if (!empty(ff_capabilities()['replyMail'])): ?>
<label class="comment-subscribe"><input type="checkbox" name="ff_notify" value="1"> <?= ff_e(ff_t('commentNotify')) ?></label>
<?php endif; ?>
<div class="comment-actions"><div data-emoji data-picker="emoji" hidden>
<button type="button" data-picker-toggle aria-expanded="false" aria-label="<?= ff_e(ff_t('commentEmoji')) ?>" title="<?= ff_e(ff_t('commentEmoji')) ?>"><?= \FireflyTheme\BannerIcons::render('mdi:emoticon-outline') ?></button>
<div class="comment-panel emoji-panel" hidden>
<div class="emoji-tabs"><button type="button" aria-pressed="true" data-set="emoji">Emoji</button><button type="button" aria-pressed="false" data-set="faces"><?= ff_e(ff_t('commentKaomoji')) ?></button></div>
<div class="expression-groups" data-emoji-groups="<?= ff_e(ff_t('commentEmojiGroups')) ?>" data-face-groups="<?= ff_e(ff_t('commentFaceGroups')) ?>"></div>
<div class="emoji-grid"></div></div></div>
<div class="comment-send"><button type="button" data-preview-toggle data-edit="<?= ff_e(ff_t('commentEdit')) ?>" data-preview="<?= ff_e(ff_t('commentPreview')) ?>" aria-pressed="false" hidden><?= ff_e(ff_t('commentPreview')) ?></button>
<button class="submit" type="submit"><?= ff_e(ff_t('commentSubmit')) ?></button></div></div>
<p role="status" aria-live="polite"></p>
<?php if ($this->options->commentsAntiSpam): ?><noscript><?= ff_e(ff_t('commentNeedsScript')) ?></noscript><?php endif; ?>
</form></div>
<?php else: ?><p><?= ff_e(ff_t('commentsClosed')) ?></p><?php endif; ?>
<?php if ($comments->have()): $comments->listComments(['ffExtras'=>$extras,'ffDefaultAvatar'=>$defaultAvatar,'avatarSize'=>48,'dateFormat'=>'Y-m-d','replyWord'=>ff_e(ff_t('commentReply'))]); $comments->pageNav(); elseif ($this->allow('comment')): ?><p class="comment-empty"><?= ff_e(ff_t('commentEmpty')) ?></p><?php endif; ?>
</section>
