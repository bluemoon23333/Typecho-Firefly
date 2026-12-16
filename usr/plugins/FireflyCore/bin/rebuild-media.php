<?php
if (PHP_SAPI!=='cli') {
    http_response_code(404);
    exit;
}

$after = filter_var($argv[1] ?? '0',FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
$limit = filter_var($argv[2] ?? '10',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>50]]);
if ($after===false || $limit===false) {
    fwrite(STDERR,"Usage: php rebuild-media.php [after-cid] [limit: 1-50]\n");
    exit(2);
}
$root = dirname(__DIR__,4);
if (!is_file($root.'/config.inc.php')) {
    fwrite(STDERR,"Run this command from an installed Typecho plugin directory.\n");
    exit(2);
}
chdir($root);
require $root.'/config.inc.php';
$result = \TypechoPlugin\FireflyCore\Module\Media::warmBatch($after,$limit);
echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
