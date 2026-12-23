set -e

grep -q '^APP_KEY=base64' .env || php artisan key:generate
[ -f storage/powersync-private.key ] || php artisan powersync:keys
php artisan migrate --force

exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload
