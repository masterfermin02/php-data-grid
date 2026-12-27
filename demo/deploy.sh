#!/usr/bin/env bash
# Prepares the public demo on a server with PHP-FPM. Laravel Forge runs it on every deployment.
set -euo pipefail
cd "$(dirname "$0")"

composer install --no-dev --optimize-autoloader --no-interaction

rm -f storage/shop.sqlite
php -r 'require "vendor/autoload.php"; Demo\Database::connect();'
touch storage/public # turns on the public version, see Visitor.php

# PHP reads this file in the web directory. Forge does not serve files that start with a dot.
cat > public/.user.ini <<'INI'
display_errors = Off
log_errors = On
file_uploads = Off
post_max_size = 64K
max_input_vars = 100
memory_limit = 32M
max_execution_time = 5
session.cookie_secure = On
session.cookie_httponly = On
session.cookie_samesite = Lax
session.use_strict_mode = On
INI
