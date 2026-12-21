#!/usr/bin/env bash
# Khôi phục web Minh Long trên máy (máy mới hoặc sau khi hỏng) từ một bản sao lưu trong backups/.
#
# Dùng (Git Bash, trong thư mục wordpress/, Docker Desktop đang bật):
#   bash khoi-phuc.sh ../backups/moc-2026-12-21-cach-d
#
# Bản sao lưu cần có: database.sql, uploads.tar.gz, plugins.csv (tên,phiên bản), plugins-active.txt
# Lưu ý: GHI ĐÈ database + ảnh của web đang chạy trên máy này.
set -euo pipefail
export MSYS_NO_PATHCONV=1

B="${1:?Cách dùng: bash khoi-phuc.sh ../backups/<tên-bản-sao-lưu>}"
for f in database.sql uploads.tar.gz plugins.csv plugins-active.txt; do
  [ -f "$B/$f" ] || { echo "Thiếu $B/$f"; exit 1; }
done
wp() { docker compose run --rm -T cli wp "$@"; }

echo "== Bật WordPress + database"
docker compose up -d
for i in $(seq 1 60); do
  docker compose exec -T db mariadb-admin ping -h 127.0.0.1 --protocol=tcp -uwp -pwp_local_only --silent >/dev/null 2>&1 && break
  sleep 2
done
# Lần đầu container WordPress chép mã nguồn vào ổ dữ liệu, đợi xong
for i in $(seq 1 60); do
  docker compose exec -T wordpress test -f /var/www/html/wp-includes/version.php && break
  sleep 2
done

echo "== Nạp database"
wp db import - < "$B/database.sql"
# Máy cũ có thể còn mã nguồn WordPress cũ trong ổ dữ liệu Docker → nâng lên bản mới nhất
# (plugin mới như WooCommerce 11 không chạy trên WordPress cũ)
wp core update < /dev/null
wp core update-db

echo "== Cài plugin đúng phiên bản"
tail -n +2 "$B/plugins.csv" | tr -d '\r' | while IFS=, read -r name version; do
  case "$name" in akismet|hello) continue ;; esac
  wp plugin install "$name" --version="$version" --force --quiet < /dev/null
done
wp plugin activate $(tr -d '\r' < "$B/plugins-active.txt" | tr '\n' ' ')

echo "== Gói tiếng Việt (WordPress + plugin)"
wp language core install vi --activate < /dev/null || true
wp language plugin install --all vi < /dev/null || true
wp language core update < /dev/null || true
wp language plugin update --all < /dev/null || true

echo "== Nạp ảnh (uploads)"
docker compose exec -T wordpress sh -c 'rm -rf /var/www/html/wp-content/uploads && tar -xzf - -C /var/www/html/wp-content && chown -R www-data:www-data /var/www/html/wp-content/uploads' < "$B/uploads.tar.gz"

echo "== Đường dẫn đẹp (.htaccess)"
docker compose exec -T wordpress sh -c 'cat > /var/www/html/.htaccess && chown www-data:www-data /var/www/html/.htaccess' <<'HT'
# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress
HT
wp rewrite flush
wp cache flush

echo "== Xong. Mở http://localhost:${ML_PORT:-3000} (admin: /wp-admin)"
