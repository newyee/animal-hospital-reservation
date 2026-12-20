FROM php:8.5-fpm-trixie

# git と unzip は Composer がライブラリを取得・展開するときに使う
# pdo_pgsql は PostgreSQL への接続、pcntl は開発ツールの laravel/pail に必要
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libpq-dev \
    && docker-php-ext-install pdo_pgsql pcntl \
    && rm -rf /var/lib/apt/lists/*

# 開発用の設定（エラーを詳しく表示するなど）を使う
RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

# 開発環境専用: PHP-FPM を root で動かす（理由は zz-dev.conf を参照）
COPY zz-dev.conf /usr/local/etc/php-fpm.d/zz-dev.conf
CMD ["php-fpm", "--allow-to-run-as-root"]
