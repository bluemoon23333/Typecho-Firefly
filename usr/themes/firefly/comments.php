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
$partialComments = \FireflyTheme\PageNavigation::enabled($this);
$commentToken = $partialComments && $this->allow('comment') && $this->options->commentsAntiSpam
    ? \Widget\Security::alloc()->getToken(\Typecho\Request::getInstance()->getRequestUrl()) : '';
?>
<section id="comments" class="card-base comments la-block" data-cid="<?= (int)$this->cid ?>" tabindex="-1" data-clarity-mask="true"<?= $partialComments ? ' data-ff-comment-core' : '' ?>>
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
<?php if ($this->user->hasLogin()): ?>
<p><a href="<?= ff_e($this->options->profileUrl) ?>"><?= ff_e($this->user->screenName) ?></a> · <a href="<?= ff_e($this->options->logoutUrl) ?>"><?= ff_e(ff_t('commentSignOut')) ?></a></p>
<?php else: ?>
<div class="identity">
<label><?= ff_e(ff_t('commentName')) ?><input placeholder="<?= ff_e(ff_t('commentRequired')) ?>" id="author" name="author" required autocomplete="name" value="<?php $this->remember('author'); ?>"></label>
<label><?= ff_e(ff_t('commentEmail')) ?><input placeholder="<?= ff_e(ff_t($this->options->commentsRequireMail ? 'commentRequired' : 'commentOptional')) ?>" id="mail" name="mail" type="email" autocomplete="email" <?= $this->options->commentsRequireMail ? 'required' : '' ?> value="<?php $this->remember('mail'); ?>"></label>
<label><?= ff_e(ff_t('commentWebsite')) ?><input placeholder="<?= ff_e(ff_t($this->options->commentsRequireUrl ? 'commentRequired' : 'commentOptional')) ?>" id="url" name="url" type="url" autocomplete="url" <?= $this->options->commentsRequireUrl ? 'required' : '' ?> value="<?php $this->remember('url'); ?>"></label></div>
<?php endif; ?>
<label class="sr-only" for="textarea"><?= ff_e(ff_t('commentText')) ?></label>
<div class="comment-compose">
<textarea rows="4" name="text" id="textarea" required placeholder="<?= ff_e(ff_t('commentHint')) ?>"></textarea>
<div class="comment-preview" data-comment-preview hidden></div>
<span class="comment-length" hidden></span>
</div>
<?php if (!empty(ff_capabilities()['replyMail'])): ?>
<label class="comment-subscribe"><input type="checkbox" name="ff_notify" value="1"> <?= ff_e(ff_t('commentNotify')) ?></label>
<?php endif; ?>
<div class="comment-actions"><div data-emoji hidden><?php foreach (['✨','🌱','😊','❤️','👍','🎉','🤔','🌸'] as $emoji): ?><button type="button"><?= $emoji ?></button><?php endforeach; ?></div>
<div class="comment-send"><button type="button" data-preview-toggle data-edit="<?= ff_e(ff_t('commentEdit')) ?>" data-preview="<?= ff_e(ff_t('commentPreview')) ?>" aria-pressed="false" hidden><?= ff_e(ff_t('commentPreview')) ?></button>
<button class="submit" type="submit"><?= ff_e(ff_t('commentSubmit')) ?></button></div></div>
<p role="status" aria-live="polite"></p>
<?php if ($this->options->commentsAntiSpam): ?><noscript><?= ff_e(ff_t('commentNeedsScript')) ?></noscript><?php endif; ?>
</form></div>
<?php else: ?><p><?= ff_e(ff_t('commentsClosed')) ?></p><?php endif; ?>
<?php if ($comments->have()): $comments->listComments(['dateFormat'=>'Y-m-d H:i','replyWord'=>ff_e(ff_t('commentReply'))]); $comments->pageNav(); elseif ($this->allow('comment')): ?><p class="comment-empty"><?= ff_e(ff_t('commentEmpty')) ?></p><?php endif; ?>
</section>
