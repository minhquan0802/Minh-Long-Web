# Website Minh Long

Website giới thiệu dịch vụ IT và catalogue thiết bị của **Minh Long** ([minhlongtek.com](https://minhlongtek.com)).
Làm bằng **WordPress + WooCommerce** với theme riêng.

Web **không bán hàng online**: có giá nhưng không có giỏ hàng / thanh toán. Khách gọi điện, chat Zalo,
hoặc mua qua Shopee / TikTok Shop (link affiliate).

![Trang chủ](wordpress/themes/minhlong/screenshot.jpg)

## Tính năng chính

- Danh mục sản phẩm, thương hiệu, giá "Liên hệ" khi chưa có giá
- Nút **Gọi**, **Zalo** (tự copy thông tin sản phẩm), **Mua trên Shopee / TikTok Shop** — nhập link trong admin
- Dịch vụ IT (Helpdesk, Onsite, camera, mạng…) với giá tham khảo
- Hotline, Zalo, banner, số liệu trang chủ chỉnh trong **Giao diện → Tuỳ biến**
- Ảnh tải lên tự thu nhỏ và chuyển sang WebP để đỡ tốn dung lượng host

## Cấu trúc

```
├── docs/                     Kế hoạch, ghi chú (nhập bảng giá hàng loạt…)
└── wordpress/
    ├── docker-compose.yml    Môi trường chạy trên máy: PHP 8.4 + MariaDB + WP-CLI
    ├── khoi-phuc.sh          Khôi phục web từ bản sao lưu (máy mới / sau khi hỏng)
    ├── import/               Nội dung mẫu (sản phẩm, dịch vụ, bài viết, ảnh)
    └── themes/minhlong/      Theme của Minh Long — phần duy nhất đưa lên hosting
```

Không có trong git: `backups/` (database + ảnh), `excel/` (bảng giá nhà cung cấp), `.wp-admin-pass.local`.

## Chạy trên máy

Cần **Docker Desktop**. Trong thư mục `wordpress/`:

```bash
docker compose up -d      # bật
docker compose stop       # tắt (dữ liệu vẫn giữ)
```

Mở http://localhost:3000 — quản trị: http://localhost:3000/wp-admin

Lần đầu trên máy mới, hoặc cần đưa web về một bản sao lưu:

```bash
bash khoi-phuc.sh ../backups/<tên-bản-sao-lưu>
```

Chi tiết (sao lưu, nhập nội dung mẫu, chuyển máy): [wordpress/README.md](wordpress/README.md).

## Hosting

Hosting cPanel **AZDIGI** (PHP 8.4, LiteSpeed). Web mới được dựng thử ở `new.minhlongtek.com`,
hoàn thiện rồi mới thay cho web cũ ở `minhlongtek.com`.

## Lịch sử

Bản cũ làm bằng Next.js + Payload CMS: git tag `nextjs-payload`.
