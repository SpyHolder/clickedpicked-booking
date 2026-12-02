#!/bin/sh
set -e

cd /var/www/html

# Pastikan struktur direktori storage tersedia saat memakai volume Docker baru
mkdir -p \
    storage/app/public/frames \
    storage/app/private/payment-proofs \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/testing \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

# Salin contoh template frame bawaan jika belum ada di volume storage
if [ -d /var/www/html/docker/seed-assets/frames ]; then
    for file in /var/www/html/docker/seed-assets/frames/*.svg; do
        [ -e "$file" ] || continue
        base=$(basename "$file")
        if [ ! -f "storage/app/public/frames/$base" ]; then
            cp "$file" "storage/app/public/frames/$base"
        fi
    done
fi

# Pastikan symlink public/storage mengarah relatif ke ../storage/app/public
ln -sfn ../storage/app/public /var/www/html/public/storage
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

# Tangani APP_KEY otomatis jika user langsung menjalankan Docker tanpa mengatur APP_KEY terlebih dahulu
KEY_FILE="/var/www/html/storage/framework/.app_key"
if [ -z "${APP_KEY:-}" ]; then
    if [ -f "$KEY_FILE" ]; then
        APP_KEY=$(cat "$KEY_FILE")
    else
        APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
        echo "$APP_KEY" > "$KEY_FILE"
        chown www-data:www-data "$KEY_FILE"
        echo "[INFO] APP_KEY tidak disetel; membuat kunci sementara persisten di storage volume. Untuk produksi, tetapkan APP_KEY di .env.docker."
    fi
    export APP_KEY
fi

# Tunggu database siap menerima koneksi (jika memakai MySQL)
if [ "${DB_CONNECTION:-mysql}" = "mysql" ] && [ -n "${DB_HOST:-}" ]; then
    echo "[INFO] Menunggu MySQL di ${DB_HOST}:${DB_PORT:-3306}..."
    tries=0
    until php -r "
        try {
            new PDO(
                'mysql:host=' . getenv('DB_HOST') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';dbname=' . getenv('DB_DATABASE'),
                getenv('DB_USERNAME'),
                getenv('DB_PASSWORD'),
                [PDO::ATTR_TIMEOUT => 3]
            );
            exit(0);
        } catch (Throwable \$e) {
            exit(1);
        }
    " >/dev/null 2>&1; do
        tries=$((tries + 1))
        if [ "$tries" -ge 30 ]; then
            echo "[ERROR] Database tidak merespons setelah 60 detik."
            exit 1
        fi
        sleep 2
    done
    echo "[INFO] Database terhubung."
fi

# Hanya container utama (php-fpm) yang menjalankan migrasi, seeding awal, dan cache Laravel
if [ "$1" = "php-fpm" ]; then
    if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
        echo "[INFO] Menjalankan migrasi database..."
        php artisan migrate --force
    fi

    if [ "${AUTO_SEED_EMPTY_DB:-true}" = "true" ]; then
        ADMIN_COUNT=$(php -r "
            require 'vendor/autoload.php';
            \$app = require 'bootstrap/app.php';
            \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            try {
                echo \App\Models\Admin::count();
            } catch (Throwable \$e) {
                echo -1;
            }
        ")
        if [ "$ADMIN_COUNT" = "0" ]; then
            echo "[INFO] Database kosong terdeteksi, menjalankan DatabaseSeeder awal..."
            php artisan db:seed --force
        fi
    fi

    if [ "${APP_ENV:-production}" = "production" ]; then
        php artisan config:cache
        php artisan route:cache
        php artisan view:cache
    else
        php artisan optimize:clear
    fi

    exec "$@"
fi

# Untuk worker (queue / scheduler), jalankan sebagai user www-data
exec su-exec www-data "$@"
