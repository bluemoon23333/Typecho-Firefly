<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
$searchPageForm = true;
?>
<h1><span><?= ff_layout_icon('search') ?></span><?= ff_e(ff_t('search')) ?></h1>
<?php require __DIR__.'/search-form.php'; ?>
