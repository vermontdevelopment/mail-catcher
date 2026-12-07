#!/bin/sh
# Runs the test suite on the lowest (L9) and highest (L13) supported Laravel.
# Needs only Docker; images are built once and cached.
set -e
cd "$(dirname "$0")"

cacheDir="$HOME/.cache/mail-catcher-composer"
mkdir -p "$cacheDir"

runTests() {
    phpVersion="$1"
    composerArgs="$2"

    docker build -q -t "mail-catcher-test:$phpVersion" --build-arg "PHP_VERSION=$phpVersion" -f docker/test.Dockerfile docker > /dev/null
    docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd)":/app -w /app \
        -e COMPOSER_HOME=/tmp/composer -v "$cacheDir":/tmp/composer/cache \
        "mail-catcher-test:$phpVersion" sh -c "composer update $composerArgs -q && composer test"
}

echo "=== Laravel 9 / PHP 8.1 ==="
# Composer 2.9+ hides all L9-L11 releases with security advisories; test-only vendor, never deployed
runTests 8.1 '--with "orchestra/testbench:^7.0" --no-security-blocking'

echo "=== Laravel 13 / PHP 8.5 ==="
runTests 8.5 '--with "orchestra/testbench:^11.0"'
