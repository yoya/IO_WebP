<?php

if (is_readable('vendor/autoload.php')) {
    require 'vendor/autoload.php';
} else {
    require_once 'IO/WebP.php';
}

$options = getopt("f:");

function usage() {
    echo "Usage: php webprebuild.php -f <webpfile>".PHP_EOL;
    echo "ex) php webprebuild.php -f input.webp > output.webp".PHP_EOL;
}

if (isset($options['f']) === false) {
    usage();
    exit(1);
}
$webpfile = $options['f'];

if ($webpfile === "-") {
    $webpfile = "php://stdin";
} else if (is_readable($webpfile) === false) {
    usage();
    exit(1);
}

$webpdata = file_get_contents($webpfile);

$webp = new IO_WebP();
try {
    $webp->parse($webpdata);
    $out = $webp->build();
} catch (Exception $e) {
    fprintf(STDERR, "%s".PHP_EOL, $e->getMessage());
    exit(1);
}
echo $out;

exit(0);
