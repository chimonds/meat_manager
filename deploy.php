<?php

namespace Deployer;

/**
 * Zero-downtime deploys with Deployer (https://deployer.org).
 *
 * Run from the project root with the standalone phar:
 *   curl -LO https://deployer.org/deployer.phar
 *   php deployer.phar deploy production
 *   php deployer.phar rollback production
 *
 */
require 'recipe/laravel.php';

set('application', 'meat_manager');
set('repository', 'ssh://git@git.nyamaerp.com:2222/maitha.manyala/meat_manager.git');
set('keep_releases', 5);
// Windows' OpenSSH cannot share one connection between commands ("getsockname failed: Not a socket").
set('ssh_multiplexing', PHP_OS_FAMILY !== 'Windows');

host('production')
    ->setHostname('178.62.30.143')
    ->set('remote_user', 'deploy')
    ->set('deploy_path', '/var/www/meat_manager')
    ->set('branch', 'main');

desc('Build the CSS and JS with Vite');
task('build:assets', function (): void {
    cd('{{release_path}}');
    run('npm install --no-audit --no-fund');
    run('npm run build');
    run('rm -rf node_modules');
});

desc('Back up the database before migrating, keeping the newest 14 dumps');
task('db:backup', function (): void {
    run('mkdir -p {{deploy_path}}/backups');
    // pipefail stops the deploy if mysqldump fails, instead of saving an empty dump.
    // --no-tablespaces: MySQL 8 refuses tablespace info to users without the PROCESS privilege.
    run('set -o pipefail; mysqldump --single-transaction --no-tablespaces meat_manager | gzip > {{deploy_path}}/backups/$(date +%Y%m%d-%H%M%S).sql.gz');
    run('ls -1t {{deploy_path}}/backups/*.sql.gz | tail -n +15 | xargs -r rm');
});

desc('Reload PHP-FPM so it serves the new release');
task('server:reload', function (): void {
    run('sudo /usr/bin/systemctl reload php8.4-fpm');
});

after('deploy:vendors', 'build:assets');
before('artisan:migrate', 'db:backup');
after('deploy:symlink', 'server:reload');
// Workers finish their current job and exit; Supervisor starts them again on the new release.
after('deploy:symlink', 'artisan:queue:restart');
after('deploy:failed', 'deploy:unlock');