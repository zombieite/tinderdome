<?php

declare(strict_types=1);

$root = getenv('YAA_TEST_ROOT');
$vendor = getenv('YAA_TEST_VENDOR');
if (!is_string($root) || !preg_match('~^/tmp/yaa-regression\.[a-zA-Z0-9]{8}$~D', $root)
    || !is_dir($root) || !is_string($vendor) || !is_dir($vendor)
    || !preg_match('/^[0-9]{1,5}$/D', getenv('YAA_TEST_PORT') ?: '')
    || !preg_match('/^[a-f0-9]{48}$/D', getenv('YAA_TEST_PASSWORD') ?: '')) {
    throw new RuntimeException('Use bash regression-tests/run.sh to provision the disposable test environment.');
}

$loader = require $vendor.'/autoload.php';
$loader->setPsr4('App\\', [dirname(__DIR__).'/app']);
Illuminate\Support\Env::getRepository()->set('APP_ENV', 'testing');
Illuminate\Support\Env::getRepository()->set('SIGNUP_CODE', 'fixture-signup-code');
foreach (['CONFIG', 'EVENTS', 'PACKAGES', 'ROUTES', 'SERVICES'] as $cache) {
    $path = $root.'/bootstrap/cache/'.strtolower($cache).'.php';
    // Some Laravel cache paths check these arrays before consulting the environment repository.
    $_ENV['APP_'.$cache.'_CACHE'] = $_SERVER['APP_'.$cache.'_CACHE'] = $path;
    Illuminate\Support\Env::getRepository()->set('APP_'.$cache.'_CACHE', $path);
}
require __DIR__.'/SiteTestCase.php';
