<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
$this->need('header.php');
if (!$this->hidden && in_array($this->template,['rss.php','atom.php'],true)) {
    $this->need('partials/feed-page.php');
} elseif (!$this->hidden && $this->template === 'timeline.php') {
    $this->need('partials/timeline.php');
} elseif (!$this->hidden && $this->template === 'series.php') {
    $this->need('partials/series.php');
}
$this->need('partials/entry.php');
$this->need('footer.php');
