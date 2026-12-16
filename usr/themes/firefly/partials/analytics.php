<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$config = \FireflyTheme\Analytics::config();
$json = json_encode($config,JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$receivers = array_intersect_key(['google'=>'Google Analytics','clarity'=>'Microsoft Clarity','umami'=>'Umami','la'=>'51LA'],$config);
$basePath = parse_url($this->options->siteUrl,PHP_URL_PATH) ?: '/';
$replay = isset($config['clarity']) || !empty($config['umami']['replay']) || !empty($config['la']['record']);
?>
<aside class="ff-analytics" data-ff-analytics="<?= ff_e($json) ?>" data-ff-analytics-ask="<?= ff_opt('ffAnalyticsAsk','on')==='off' ? 'off' : 'on' ?>" data-ff-analytics-site="<?= ff_e($basePath) ?>"
    data-ff-analytics-revision="<?= hash('sha256',$json) ?>" aria-label="<?= ff_e(ff_t('analyticsSettings')) ?>" hidden>
  <section id="ff-analytics-panel" aria-labelledby="ff-analytics-title" hidden>
    <h2 id="ff-analytics-title"><?= ff_e(ff_t('analyticsSettings')) ?></h2>
    <p><?= ff_e(ff_t($replay ? 'analyticsExplainReplay' : 'analyticsExplain')) ?></p>
    <p class="ff-analytics-receivers"><?= ff_e(implode(' · ',$receivers)) ?></p>
    <div class="ff-analytics-actions">
      <button type="button" data-analytics-decline><?= ff_e(ff_t('analyticsDecline')) ?></button>
      <button type="button" data-analytics-accept><?= ff_e(ff_t('analyticsAccept')) ?></button>
    </div>
  </section>
  <button type="button" class="ff-analytics-open" data-analytics-open aria-expanded="false" aria-controls="ff-analytics-panel" hidden><?= ff_e(ff_t('analyticsSettings')) ?></button>
</aside>
