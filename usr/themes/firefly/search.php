<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
$enhanced = is_callable(ff_capabilities()['find'] ?? null);
if ($enhanced) {
    $query = $this->request->get('ffQuery',$this->request->get('keywords',$this->getArchiveSlug()));
    if (is_string($query) && mb_strlen($query) <= 80) {
        $this->setArchiveSlug($query);
        $this->setArchiveTitle($query);
    }
}
$this->need('header.php');
echo '<div class="ff-search-view"><section class="card-base ff-search-page">';
$this->need('partials/search-heading.php');
echo '</section>';
$this->need($enhanced ? 'partials/enhanced-search.php' : 'partials/list.php');
echo '</div>';
$this->need('footer.php');
