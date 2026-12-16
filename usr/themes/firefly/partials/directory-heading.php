<?php
if (!defined('__TYPECHO_ROOT_DIR__') || $this->hidden) return;
$icon = match ($this->template) {
    'friends.php' => 'group',
    'sponsor.php' => 'favorite',
    'guestbook.php' => 'chat',
};
?>
<header class="directory-heading">
    <span class="directory-icon"><?= ff_layout_icon($icon) ?></span>
    <div><h1><?= ff_e(\FireflyTheme\Navigation::pageHeading($this)) ?></h1><p><?= ff_e(\FireflyTheme\Pages::directoryDescription($this) ?? '') ?></p></div>
</header>
