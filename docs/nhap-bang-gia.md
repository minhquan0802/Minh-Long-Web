# Nhập bảng giá nhà cung cấp hàng loạt — kế hoạch

> Trạng thái: **giai đoạn 1 + 2 đã xong** — plugin `wordpress/plugins/minhlong-bang-gia/`, trang admin "Sản phẩm → Nhập bảng giá" (21/12/2026).
> Đã nhập 403 sản phẩm thật vào web chính (cổng 3000).

## Cách dùng hằng tháng — trong admin (cho nhân viên)

**wp-admin → Sản phẩm → Nhập bảng giá**

1. Chọn file Excel nhà cung cấp gửi (chọn nhiều file cùng lúc được; **tên file phải có tên hãng**:
   `HIKVISION…`, `IMOU…`) → **Đọc file & xem trước**. Bước này chưa đổi gì trên web.
2. Xem trước: số sản phẩm mới / đổi giá (giá cũ → mới) / ẩn vì ngừng SX, danh sách chi tiết.
3. Tích "Tải ảnh chính hãng" (hikvision.com, imou.com) nếu muốn → **Xác nhận nhập vào web**. Web nhập từng lô 20 sản phẩm,
   có thanh tiến độ (403 sản phẩm ≈ 15 giây; ảnh ≈ 2 giây / ảnh). Lỡ đóng trang → mở lại lần nhập
   trong "Lịch sử" → **Tiếp tục nhập**.
4. Xong: xem kết quả. Nhập nhầm → **Hoàn tác lần nhập này** (chỉ lần gần nhất): trả giá cũ,
   chuyển sản phẩm mới tạo vào thùng rác. Tên, mô tả, ảnh đã đổi thì giữ nguyên.

File tải lên lưu ở `wp-content/uploads/ml-bang-gia/` (chặn truy cập từ ngoài), giữ 15 lần nhập gần nhất.
Trên hosting cần giới hạn PHP đủ lớn (cPanel → Select PHP Version → Options):
`upload_max_filesize 64M`, `post_max_size 64M`, `memory_limit 512M`, `max_execution_time 300`.
Máy chạy thử đã đặt sẵn trong `wordpress/php/uploads.ini`.

## Cách dùng bằng lệnh (người kỹ thuật, trong thư mục `wordpress/`, Git Bash)

1. Bỏ file Excel mới của nhà cung cấp vào `excel/` (tên file phải có tên hãng: `HIKVISION…`, `IMOU…`).
2. Xem trước (không ghi gì): xuất `excel/xem-truoc/san-pham.csv` để mở bằng Excel kiểm tra tên, giá, danh mục.
   ```bash
   MSYS_NO_PATHCONV=1 docker compose run --rm cli php -d memory_limit=1024M /usr/local/bin/wp ml-gia xem-truoc /excel/HIKVISION*.xlsx /excel/IMOU*.xlsx
   ```
3. Tải ảnh chính hãng Hikvision + IMOU (khách cho phép; ảnh đã có thì bỏ qua; ~1 giây / ảnh; không thấy thì giữ ảnh Excel):
   ```bash
   MSYS_NO_PATHCONV=1 docker compose run --rm cli php -d memory_limit=512M /usr/local/bin/wp ml-gia anh-hang /excel/HIKVISION*.xlsx /excel/IMOU*.xlsx
   ```
4. Tính trước thay đổi (bỏ `--xac-nhan`), rồi ghi thật (tạo mốc khôi phục trước khi ghi):
   ```bash
   MSYS_NO_PATHCONV=1 docker compose run --rm cli php -d memory_limit=1024M /usr/local/bin/wp ml-gia nhap /excel/HIKVISION*.xlsx /excel/IMOU*.xlsx --anh-that=/excel/anh-that --xac-nhan
   ```
   Lần đầu thêm `--xoa-hang-mau` để xoá 30 sản phẩm demo.

Ảnh: ảnh thật trong `excel/anh-that/` (tên file = mã) luôn được ưu tiên và tự thay "ảnh tạm" lấy từ Excel;
ảnh nhân viên tự gắn trong admin thì không bị đụng tới. Mã không tìm thấy ảnh hãng: `excel/anh-that/khong-thay.txt`.

## Vấn đề

Mỗi lần nhà cung cấp gửi bảng giá (Excel), nhân viên phải nhập tay từng sản phẩm vào web.
Mục tiêu: tải file Excel lên → web tự tạo / cập nhật sản phẩm, có bước xem trước trước khi ghi.

## Hiện trạng file Excel (mẫu tháng 12/2026, thư mục `excel/`, không đưa lên git)

| | Hikvision (22 MB) | IMOU (5 MB) |
|---|---|---|
| Số sheet | 15 — mỗi sheet một nhóm hàng (Cam IP, NVR, Switch, Loa, Cáp mạng…) + sheet "Mã ngừng SX" | 5 — báo giá, POE, phụ kiện + 2 sheet thông báo |
| Dòng tiêu đề | dòng 8 | dòng 3 |
| Thứ tự cột | Mã → Giá → Ảnh → Thông số → Tình trạng → Bảo hành | Tình trạng → Tên → Model → Ảnh → Thông số → Giá |
| Giá | phần lớn **"Liên hệ"** | số (1069000) |
| Dòng xen giữa | dòng trống, dòng tiêu đề nhóm | dòng nhóm "RANGER SERIES" |
| Ảnh | 296 ảnh dán vào ô | 77 ảnh dán vào ô |
| Thông số | một ô dài, ngăn bằng "•" | như trên |

→ Mỗi hãng một kiểu, mỗi tháng có thể xê dịch; có dòng rác xen giữa. Script đọc cứng vị trí cột sẽ hay vỡ.

## Kiến trúc: 2 tầng

```
Excel nhà cung cấp ──► [Bộ chuyển đổi riêng từng hãng] ──► Bảng chuẩn ──► [Bộ nhập chung] ──► WooCommerce
  (Hikvision, IMOU…)     biết cột nào ở đâu, bỏ dòng rác     (mẫu cố định)    so khớp theo mã,
                                                                               xem trước rồi mới ghi
```

- **Bộ chuyển đổi theo hãng**: mỗi hãng một cấu hình nhỏ (sheet nào, dòng tiêu đề, cột nào là mã / giá / thông số…).
  Hãng đổi mẫu → chỉ sửa phần của hãng đó. Thêm hãng mới (Dahua, Ezviz…) → thêm một bộ.
- **Bộ nhập chung**: chỉ hiểu bảng chuẩn, viết một lần.

## Bảng chuẩn

| Cột | Ví dụ | Ghi chú |
|---|---|---|
| `ma` | `IPC-A32EP-L` | **Khoá chính**. Chuẩn hoá: viết hoa, bỏ khoảng trắng thừa |
| `ten` | Camera Wifi IMOU Ranger 2 3MP | Ghép tự động nếu nhà cung cấp không có tên sẵn |
| `hang` | IMOU | → Thương hiệu (`product_brand`) |
| `danh_muc` | Camera quan sát > Camera IMOU | Theo bảng ánh xạ "tên sheet → danh mục web" |
| `gia` | 1069000 | Trống → web hiện "Liên hệ" (đã có sẵn) |
| (tình trạng) | — | Không dùng: web chỉ trưng bày giá, không có "còn / hết hàng" |
| `bao_hanh` | 24 tháng | |
| `thong_so` | các dòng "•" | Tách thành danh sách / bảng ở tab "Thông số kỹ thuật" |
| `anh` | tên file theo mã | Xem mục Ảnh |
| `nguon` | IMOU – LHVN – 12/2026 | Biết giá lấy từ bảng nào |

## Quy tắc nhập

1. **So khớp theo mã**: có rồi → cập nhật; chưa có → tạo mới. Không bao giờ tạo trùng.
2. **Không ghi đè phần đã sửa tay trên web**: lần cập nhật sau mặc định **chỉ đổi giá**.
   Tên, mô tả, ảnh, link Shopee/TikTok do Minh Long viết / gắn thì giữ nguyên.
3. **Sản phẩm không có trong bảng giá mới** → **để nguyên, không đụng tới** (không ẩn, không xoá, không "hết hàng").
   Sheet "Mã ngừng SX" → ẩn các mã đó.
4. **Giá**: theo chính sách giá (xem câu hỏi 1).
5. **Xem trước rồi mới ghi**, ví dụ:
   > 12 sản phẩm mới · 37 đổi giá (IPC-A32EP-L: 1.050.000 → 1.069.000) · 5 ngừng kinh doanh · 3 dòng lỗi (thiếu mã)

   Bấm **Xác nhận** mới ghi. Trước khi ghi: tự sao lưu + lưu giá cũ để **hoàn tác**.
6. **Loại camera** (bộ lọc "Loại camera" ở trang sản phẩm; quản lý ở **Sản phẩm → Loại camera**):
   - Mỗi loại có **từ khoá nhận diện** + **thứ tự hiển thị**. Khi nhập, camera (tên bắt đầu "Camera") tự gán loại
     theo từ khoá trong tên (từ khoá dài hơn ưu tiên: "speed dome" → PTZ thắng "dome" → bán cầu); không khớp thì
     đoán theo mã Hikvision (`DS-2DE` PTZ, `DS-2CD?T/0` thân, `DS-2CD?1/3/5` bán cầu, `DS-2CE1` thân, `DS-2CE5/7` bán cầu).
   - Loại nhân viên tích tay trong trang sửa sản phẩm **giữ nguyên** (so với loại máy gán lần trước, meta `_ml_loai_may`).
   - Không đoán được → để trống; phần xem trước có ô "camera chưa rõ loại" + danh sách mã.
   - Thêm loại / sửa từ khoá xong → bấm **"Phân loại lại camera"** ở trang Nhập bảng giá để áp cho camera đã có.

## Ảnh

- Ảnh dán trong Excel thường mờ, nhỏ; việc ghép ảnh ↔ dòng dựa vào vị trí ảnh đè lên ô → dễ lệch.
- **Chính**: ảnh theo **tên file = mã sản phẩm** (`IPC-A32EP-L.webp`), tải từ trang chính hãng.
  Chỉ gắn cho sản phẩm **mới / chưa có ảnh**.
- **Dự phòng**: ảnh trích từ Excel khi chưa có ảnh nào khác.
- Ảnh nhập vào vẫn đi qua `inc/media.php` (tự thu nhỏ ≤1920px + WebP).

## Chạy ở đâu

| Cách | Ưu | Nhược |
|---|---|---|
| **A. Trang "Nhập bảng giá" trong wp-admin** (tải Excel → xem trước → xác nhận) | Nhân viên tự làm | File 22 MB chủ yếu là ảnh: chỉ đọc phần chữ (ZipArchive + XML, không cần PhpSpreadsheet) thì nhẹ; phải chia lô (Action Scheduler của WooCommerce) để host không ngắt giữa chừng |
| B. Chạy lệnh trên máy (Docker, WP-CLI) | Nhanh, không tốn tài nguyên host | Chỉ người kỹ thuật làm được |
| C. Chuyển Excel → CSV của WooCommerce rồi dùng công cụ nhập CSV có sẵn | Ít code nhất | Ghi đè mọi cột được chọn, không có xem trước "đổi giá từ… sang…", không bảo vệ phần sửa tay |

**Đề xuất: A, làm 2 giai đoạn**

1. **Giai đoạn 1**: bộ chuyển đổi Hikvision + IMOU, bảng chuẩn, bộ nhập có xem trước
   (hàng đã có: chỉ đổi giá; hàng chưa có: tạo mới). Chạy bằng lệnh để thử với 2 file thật.
2. **Giai đoạn 2**: trang "Nhập bảng giá" trong admin cho nhân viên, có lịch sử các lần nhập + nút hoàn tác.

Trước khi chạy thật lần đầu: tạo mốc khôi phục (tag git + `backups/`), xem `backups/*/KHOI-PHUC.txt`.

## Đã chốt (21/12/2026)

1. **Giá**: lấy **y nguyên** giá lẻ trong Excel. "Liên hệ" → để trống giá (web hiện "Liên hệ").
2. **Bán tất cả** sheet sản phẩm của cả 2 file, kể cả hàng "Liên hệ".
3. **Tên sản phẩm** = dòng đầu của cột "Thông số kỹ thuật" (dòng in đậm) + Hãng + Mã, độ phân giải đưa ra cuối.
   Cắt phần sau dấu phẩy / gạch ngang và phần trong ngoặc; "3.0MP" → "3MP". Phần còn lại của ô → mô tả / thông số.

   | Mã | Dòng đầu mô tả | Tên trên web |
   |---|---|---|
   | IPC-A32EP-L | Camera wifi trong nhà quay quét 3.0MP | Camera wifi trong nhà quay quét IMOU IPC-A32EP-L 3MP |
   | DS-2CE16D0T-LPTS | Camera thân trụ Smart HybirdLight 2MP, đàm thoại 2 chiều | Camera thân trụ Smart HybirdLight Hikvision DS-2CE16D0T-LPTS 2MP |
   | DS-2FA1225-C4(EUR) | Bộ chia nguồn | Bộ chia nguồn Hikvision DS-2FA1225-C4(EUR) |

4. **Hai sheet "Giải pháp Văn phòng / Nhà máy"** → 2 trang giải pháp liệt kê thiết bị, mỗi thiết bị link tới sản phẩm;
   mã chưa có ở sheet khác → tạo sản phẩm giá "Liên hệ".
5. **Xoá 30 sản phẩm mẫu (demo)** trước khi nhập hàng thật (tạo mốc khôi phục trước).
6. **Danh mục theo loại, lọc theo hãng**: Camera quan sát > Camera IP / Camera TVI / Camera Wifi;
   Đầu ghi hình > NVR / DVR; Thiết bị mạng > Switch / Router / Wifi; Phụ kiện > Nguồn / Thẻ nhớ / Cáp mạng / Loa.
   Hãng (Hikvision, IMOU, SanDisk…) chọn ở bộ lọc Thương hiệu.

## Phân loại sheet (khảo sát 21/12/2026)

| Loại | Sheet | Xử lý |
|---|---|---|
| Bảng giá chuẩn | Hikvision: LOA, Cam TVI, DVR, Cam1-IPC, Wifi Camera, Cam IP, Cam IP-HUN, NVR, Switch, Router Wifi · IMOU: Báo giá IMOU, IMOU POE | Nhập sản phẩm; dòng nhóm ("CAMERA D0T Smart Hybrid Light", "RANGER SERIES") = dòng sản phẩm |
| Mẫu bảng khác | Cáp mạng (1 sản phẩm trải 3–4 dòng) · Thẻ nhớ + Nguồn + Chân đế (nhiều hãng: SanDisk, Dahua, Kabevision…; có "giá số lượng") | Bộ đọc riêng; hãng lấy theo dòng "THƯƠNG HIỆU …" |
| Danh sách điều khiển | Mã ngừng SX (mã ngừng + mã thay thế) · THÔNG BÁO IMOU (giá cũ → mới, sản phẩm mới) | Không thành sản phẩm. Mã ngừng → ẩn; THÔNG BÁO → đối chiếu giá, lệch thì báo ở bước xem trước |
| Thông tin | Tin moi, Khuyến cáo bảo hành | Bỏ qua |
| Gói giải pháp | Giải pháp Văn phòng, Giải pháp Nhà máy | Trang giải pháp (mục 4 ở trên) |

- Phụ kiện nguồn / adapter (DS-2FA…, DSA-12PFG…) lặp ở đầu 5 sheet Hikvision cùng mã cùng giá → **gộp theo mã**.
- Ước tính ~450 sản phẩm (Hikvision ~350, IMOU ~60, phụ kiện ~30); phần lớn mã Hikvision là "Liên hệ".
- Vị trí dòng tiêu đề và thứ tự cột khác nhau giữa các sheet → nhận diện cột theo chữ trong dòng tiêu đề, không theo vị trí.

## Còn mở

- **Ai nhập hằng tháng** (người chạy lệnh hay nhân viên văn phòng) — chỉ ảnh hưởng giai đoạn 2 (trang trong admin).
