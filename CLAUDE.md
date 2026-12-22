# Claude Code

## Project notes
- Website giới thiệu + catalogue thiết bị IT và dịch vụ cho Minh Long (minhlongtek.com). **Không phải web bán hàng**: có giá nhưng không giỏ hàng / thanh toán; khách gọi hoặc chat Zalo.
- Làm code trên máy: `wordpress/docker-compose.yml` (PHP 8.4 + MariaDB, cổng 3000). Nội dung chính nằm trên host: muốn máy giống host thì `bash keo-tu-host.sh` (trong `wordpress/`; chỉ đọc host, ghi đè DB máy sau khi sao lưu vào `backups/truoc-keo-host/`). Không bao giờ đẩy DB máy lên host.
- Web hoàn thiện sẽ chuyển lên hosting cPanel AZDIGI (gói Pro Platinum 1, LiteSpeed, PHP 8.4, 6 GB), tên miền chính `minhlongtek.com`. Mọi code phải chạy được trên PHP 8.4.
- Trang WooCommerce dùng đường dẫn tiếng Việt: `/san-pham/`, `/danh-muc-san-pham/…`, `/gio-hang/`, `/thanh-toan/`.
- Theme riêng: `wordpress/themes/minhlong/`. WooCommerce chạy chế độ trưng bày (`inc/woocommerce.php`), dịch vụ là post type `dich-vu` (`inc/services.php`), thông tin liên hệ/trang chủ chỉnh trong Tuỳ biến (`inc/customizer.php`).
- Ảnh tải lên (`inc/media.php`): tự thu về ≤1920px + WebP, chỉ tạo 5 cỡ (thumbnail, medium, ml-card, woocommerce_thumbnail 500 không cắt, woocommerce_single). Cần cỡ mới → thêm vào đó rồi `wp media regenerate --yes`.
- Ngôn ngữ giao diện và admin: tiếng Việt. Màu theo logo Minh Long (`--ml-blue #1a6fb5`, `--ml-navy #0b2e59`), font Roboto.
- WP-CLI: `MSYS_NO_PATHCONV=1 docker compose run --rm cli wp ...` (chạy trong `wordpress/`; Git Bash cần `MSYS_NO_PATHCONV=1`).
- Nội dung mẫu: `wordpress/import/import.php` (chạy lại không tạo trùng).
- Bản Next.js + Payload cũ: git tag `nextjs-payload`.
- Nhập bảng giá nhà cung cấp: plugin `wordpress/plugins/minhlong-bang-gia/` (admin: Sản phẩm → Nhập bảng giá; lệnh `wp ml-gia …`), hướng dẫn `docs/nhap-bang-gia.md`.
- Bản thử trên host: https://minhquan0802.id.vn (AZDIGI, thư mục `~/minhquan0802.id.vn`, SSH cổng 2210). GitHub Actions `.github/workflows/trien-khai.yml`: kiểm tra PHP 8.4 rồi rsync theme `minhlong` + plugin `minhlong-bang-gia` lên host khi push `main`. Database / ảnh trên host không bị đụng; giá và sản phẩm nhập trực tiếp trên host. Trước mỗi lần deploy tự sao lưu DB vào `~/sao-luu-db` (giữ 10 bản); khôi phục: `gzip -dc ~/sao-luu-db/<file>.sql.gz | wp --path=~/minhquan0802.id.vn db import -`.
