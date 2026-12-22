#!/usr/bin/env bash
# Kéo nội dung từ host (bản chính) về máy: database + ảnh mới → localhost giống hệt host.
# CHỈ ĐỌC từ host, không ghi gì lên host. GHI ĐÈ database trên máy (có sao lưu trước).
#
# Dùng (Git Bash, trong thư mục wordpress/, Docker Desktop đang bật):
#   bash keo-tu-host.sh              # database + ảnh còn thiếu
#   bash keo-tu-host.sh --khong-anh  # chỉ database
#
# Cần: khoá SSH vào host + tên gọi tắt "minhlong-host" trong ~/.ssh/config (không để trong repo vì repo công khai):
#   Host minhlong-host
#     HostName <IP host>
#     Port <cổng SSH>
#     User <user cPanel>
#     IdentityFile ~/.ssh/<khoá>
#     IdentitiesOnly yes
set -euo pipefail
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")"

# Nhấp đúp vào file (Git Bash mở cửa sổ riêng, SHLVL=1) → giữ cửa sổ khi xong / khi lỗi để đọc kết quả
tam=""
don_dep() {
  local ma=$?
  [ -n "$tam" ] && rm -f "$tam" "$tam".ds*
  if [ "${SHLVL:-2}" -le 1 ] && [ -t 0 ]; then
    [ "$ma" -ne 0 ] && echo && echo "CÓ LỖI (mã $ma), xem dòng phía trên."
    read -rp "Nhấn Enter để đóng cửa sổ..." _ || true
  fi
}
trap don_dep EXIT

HOST="${ML_HOST:-minhlong-host}"
THU_MUC="${ML_HOST_DIR:-minhquan0802.id.vn}"          # thư mục web trên host (trong ~)
URL_HOST="${ML_HOST_URL:-https://minhquan0802.id.vn}"
URL_MAY="http://localhost:${ML_PORT:-3000}"
ANH=1; [ "${1:-}" = "--khong-anh" ] && ANH=0
SAO_LUU=../backups/truoc-keo-host
LOC='post-quantum|store now|openssh.com/pq'

wp() { docker compose run --rm -T cli wp "$@"; }
tren_host() { ssh -o BatchMode=yes "$HOST" "$@" 2> >(grep -v -E "$LOC" >&2); }

echo "== Kiểm tra"
docker info >/dev/null 2>&1 || { echo "Docker Desktop chưa bật."; exit 1; }
tren_host true || { echo "Không SSH được vào '$HOST' (xem ~/.ssh/config)."; exit 1; }
docker compose up -d >/dev/null
for i in $(seq 1 60); do
  docker compose exec -T db mariadb-admin ping -h 127.0.0.1 --protocol=tcp -uwp -pwp_local_only --silent >/dev/null 2>&1 && break
  sleep 2
done

echo "== Sao lưu database trên máy trước khi ghi đè"
mkdir -p "$SAO_LUU"
f="$SAO_LUU/db-may-$(date +%Y%m%d-%H%M%S).sql.gz"
wp db export - 2>/dev/null | gzip > "$f"
ls -1t "$SAO_LUU"/db-may-*.sql.gz | tail -n +6 | xargs -r rm -f    # giữ 5 bản
echo "   $f"

echo "== Lấy database từ host"
tam="$(mktemp)"
tren_host "wp --path=\$HOME/$THU_MUC db export - 2>/dev/null | gzip" > "$tam"
gzip -dc "$tam" | tail -c 300 | grep -q 'Dump completed' || { echo "Bản database tải về bị hỏng, dừng (máy giữ nguyên)."; exit 1; }
echo "   $(du -h "$tam" | cut -f1) (đã nén)"

echo "== Nạp vào máy + đổi địa chỉ $URL_HOST → $URL_MAY"
gzip -dc "$tam" | wp db import - >/dev/null
wp search-replace "$URL_HOST" "$URL_MAY" --all-tables-with-prefix --precise --format=count | sed 's/^/   đổi: /'
wp search-replace "${URL_HOST#https://}" "${URL_MAY#http://}" --all-tables-with-prefix --precise --format=count | sed 's/^/   đổi thêm: /'

if [ "$ANH" = 1 ]; then
  echo "== Ảnh: tải những file máy chưa có"
  tren_host "cd \$HOME/$THU_MUC/wp-content/uploads && find . -type f ! -path './ml-bang-gia/2*' | LC_ALL=C sort" > "$tam.ds.host"
  docker compose exec -T wordpress sh -c 'cd /var/www/html/wp-content/uploads && find . -type f | LC_ALL=C sort' > "$tam.ds.may"
  LC_ALL=C comm -23 "$tam.ds.host" "$tam.ds.may" > "$tam.ds"
  rm -f "$tam.ds.host" "$tam.ds.may"
  n=$(grep -c . "$tam.ds" || true)
  if [ "$n" -gt 0 ]; then
    echo "   $n file mới"
    tren_host "cd \$HOME/$THU_MUC/wp-content/uploads && tar czf - -T -" < "$tam.ds" \
      | docker compose exec -T -u 33:33 wordpress tar xzf - -C /var/www/html/wp-content/uploads
  else
    echo "   không có ảnh mới"
  fi
fi

echo "== Plugin đang bật trên host mà máy chưa có"
co=$(wp plugin list --field=name 2>/dev/null | tr -d '\r')
thieu=0
for p in $(tren_host "wp --path=\$HOME/$THU_MUC plugin list --status=active --field=name" | tr -d '\r'); do
  grep -qx "$p" <<<"$co" || { echo "   thiếu: $p  (cài: docker compose run --rm cli wp plugin install $p --activate)"; thieu=1; }
done
[ "$thieu" = 0 ] && echo "   không có"

wp rewrite flush >/dev/null 2>&1 || true
wp cache flush >/dev/null 2>&1 || true
echo
echo "Xong: $URL_MAY giờ giống host. Mật khẩu admin trên máy = mật khẩu trên host."
echo "Trả lại database cũ của máy: gzip -dc $f | docker compose run --rm -T cli wp db import -"
