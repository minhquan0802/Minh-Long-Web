# Website Minh Long — bản WordPress

Website giới thiệu dịch vụ IT + catalogue thiết bị. WooCommerce chạy ở **chế độ trưng bày**: có giá, không giỏ hàng, không thanh toán — khách gọi / chat Zalo để mua.

Môi trường trên máy giống hosting AZDIGI của Minh Long: **PHP 8.4 + MariaDB**, WordPress mới nhất, WooCommerce, Contact Form 7, Flamingo. Làm xong trên máy rồi mới chuyển lên hosting (xem cuối trang).

## Chạy trên máy

Cần Docker Desktop đang bật. Trong thư mục `wordpress/`:

```bash
docker compose up -d        # bật website + database
docker compose stop         # tắt (dữ liệu vẫn giữ)
```

- Trên máy: http://localhost:3000 — quản trị: http://localhost:3000/wp-admin
- Cho người khác xem: https://minhquan0802.id.vn (Cloudflare Tunnel đang trỏ vào cổng 3000)
- Tài khoản admin: `minhlong` — mật khẩu trong file `.wp-admin-pass.local` ở thư mục gốc dự án (không đưa lên git)

## Cấu trúc

```
wordpress/
├── docker-compose.yml        WordPress (PHP 8.4) + MariaDB + WP-CLI
├── themes/minhlong/          Theme riêng của Minh Long
│   ├── style.css             Toàn bộ giao diện (màu theo logo)
│   ├── functions.php         Nạp các file trong inc/
│   ├── inc/customizer.php    Giao diện → Tuỳ biến: hotline, Zalo, banner, số liệu
│   ├── inc/woocommerce.php   Chế độ trưng bày, giá "Liên hệ", nút Gọi / Zalo
│   ├── inc/services.php      Mục "Dịch vụ" trong admin
│   └── front-page.php …      Các trang
└── import/import.php         Nhập nội dung mẫu (danh mục, sản phẩm, dịch vụ, bài viết, menu, form)
```

Chạy lại nhập nội dung (không tạo trùng):

```bash
MSYS_NO_PATHCONV=1 docker compose run --rm cli wp eval-file /import/import.php
```

## Chuyển sang máy khác / khôi phục

Git chỉ có code + ảnh mẫu. **Database, ảnh đã tải lên (uploads), bảng giá Excel, mật khẩu admin không có trong git**
→ nằm trong file zip sao lưu (`Minh_Long_Web-sao-luu-<ngày>.zip`, cất ở Google Drive / USB).

Trên máy mới (cần Docker Desktop + Git):

```bash
git clone https://github.com/minhquan0802/Minh-Long-Web.git D:/Dev/Minh_Long_Web
# Giải nén file zip sao lưu vào D:/Dev/Minh_Long_Web (ra các thư mục backups/, excel/ và file .wp-admin-pass.local)
cd D:/Dev/Minh_Long_Web/wordpress
bash khoi-phuc.sh ../backups/moc-2026-12-21-cach-d
```

Khoảng 2–5 phút (lần đầu còn tải image Docker) → mở http://localhost:3000. Đăng nhập bằng tài khoản như máy cũ.
Muốn cho người khác xem qua tên miền thì cài lại Cloudflare Tunnel (cloudflared) trên máy mới.

Tạo bản sao lưu mới (trước việc lớn, hoặc trước khi rời máy):

```bash
B=../backups/moc-$(date +%F) && mkdir -p $B
MSYS_NO_PATHCONV=1 docker compose run --rm -T cli wp db export - | sed '1{/enable the sandbox mode/d}' > $B/database.sql
MSYS_NO_PATHCONV=1 docker compose exec -T wordpress tar -czf - -C /var/www/html/wp-content uploads > $B/uploads.tar.gz
MSYS_NO_PATHCONV=1 docker compose run --rm -T cli wp plugin list --fields=name,version --format=csv > $B/plugins.csv
MSYS_NO_PATHCONV=1 docker compose run --rm -T cli wp plugin list --status=active --field=name > $B/plugins-active.txt
```

## Khi chuyển lên hosting cPanel (AZDIGI, tên miền minhlongtek.com)

0. cPanel → Select PHP Version: chọn 8.4, bật các extension `intl`, `gd`/`imagick`, `zip`, `mbstring`.
1. Cài theme: nén thư mục `themes/minhlong` thành zip → Giao diện → Giao diện → Tải lên.
2. Chuyển nội dung: dùng plugin Duplicator / All-in-One WP Migration (bản miễn phí).
3. Form liên hệ: Liên hệ → Contact Forms → "Yêu cầu tư vấn" → tab Cài đặt bổ sung → **xoá dòng `skip_mail: on`** để form gửi email thật.
4. Kiểm tra lại hotline, Zalo, địa chỉ, bản đồ trong Giao diện → Tuỳ biến → "Minh Long: Liên hệ".
