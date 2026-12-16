<?php
/**
 * 年度归档首页
 *
 * @package index
 */
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

// Typecho also selects front.php for the posts route when a static homepage is configured.
if ($this->is('front')) {
    require_once __DIR__.'/inc/view.php';
    $this->setArchiveSlug('');
    $this->setArchiveTitle(ff_t('postList'));
    $this->setArchiveUrl(\Typecho\Router::url('archive',[], $this->options->index));
    $this->need('index.php');
    return;
}

// Typecho dispatches a file homepage before initializing the archive's feed metadata.
$this->setArchiveFeedUrl($this->options->feedUrl);
$this->setArchiveFeedRssUrl($this->options->feedRssUrl);
$this->setArchiveFeedAtomUrl($this->options->feedAtomUrl);
$this->setArchiveDescription((string)$this->options->description);
$this->setArchiveUrl($this->options->siteUrl);
$this->need('header.php');
$this->need('partials/timeline.php');
$this->need('footer.php');
