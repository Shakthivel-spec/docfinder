<?php

/*
 * Boots the Laravel app against the TEST database for the concurrency scripts.
 * Never points at the real `doctorapp` database.
 */

putenv('APP_ENV=testing');
putenv('DB_DATABASE=doctorapp_test');
putenv('QUEUE_CONNECTION=sync');
putenv('MAIL_MAILER=array');
putenv('CACHE_STORE=array');
putenv('SESSION_DRIVER=array');
putenv('FCM_ENABLED=false');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
$_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = 'doctorapp_test';

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (config('database.connections.mysql.database') !== 'doctorapp_test') {
    fwrite(STDERR, "Refusing to run: not connected to doctorapp_test\n");
    exit(2);
}

return $app;
