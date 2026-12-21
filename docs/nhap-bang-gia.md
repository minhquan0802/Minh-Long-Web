# Nhập bảng giá nhà cung cấp hàng loạt — kế hoạch

> Trạng thái: **đề xuất, chưa code** (21/12/2026). Còn chờ chốt các câu hỏi ở cuối trang.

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
| `tinh_trang` | còn hàng / hết hàng / ngừng kinh doanh | Chuẩn hoá từ "HÀNG CÓ SẴN ", "Liên hệ"… |
| `bao_hanh` | 24 tháng | |
| `thong_so` | các dòng "•" | Tách thành danh sách / bảng ở tab "Thông số kỹ thuật" |
| `anh` | tên file theo mã | Xem mục Ảnh |
| `nguon` | IMOU – LHVN – 12/2026 | Biết giá lấy từ bảng nào |

## Quy tắc nhập

1. **So khớp theo mã**: có rồi → cập nhật; chưa có → tạo mới. Không bao giờ tạo trùng.
2. **Không ghi đè phần đã sửa tay trên web**: lần cập nhật sau mặc định **chỉ đổi giá + tình trạng**.
   Tên, mô tả, ảnh, link Shopee/TikTok do Minh Long viết / gắn thì giữ nguyên.
3. **Hàng có trên web nhưng không còn trong bảng mới** → "Tạm hết hàng" hoặc ẩn, **không xoá**.
   Sheet "Mã ngừng SX" → ẩn các mã đó.
4. **Giá**: theo chính sách giá (xem câu hỏi 1).
5. **Xem trước rồi mới ghi**, ví dụ:
   > 12 sản phẩm mới · 37 đổi giá (IPC-A32EP-L: 1.050.000 → 1.069.000) · 5 ngừng kinh doanh · 3 dòng lỗi (thiếu mã)

   Bấm **Xác nhận** mới ghi. Trước khi ghi: tự sao lưu + lưu giá cũ để **hoàn tác**.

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
   (hàng đã có: chỉ giá + tình trạng; hàng chưa có: tạo mới). Chạy bằng lệnh để thử với 2 file thật.
2. **Giai đoạn 2**: trang "Nhập bảng giá" trong admin cho nhân viên, có lịch sử các lần nhập + nút hoàn tác.

Trước khi chạy thật lần đầu: tạo mốc khôi phục (tag git + `backups/`), xem `backups/*/KHOI-PHUC.txt`.

## Cần chốt trước khi code

1. **Giá trên web**: lấy nguyên giá lẻ nhà cung cấp, hay Minh Long có giá riêng (± bao nhiêu %, theo hãng)?
2. **Nhập hết hay chọn lọc**: Hikvision có 15 nhóm (loa, cáp mạng, giải pháp nhà máy…) — bán hết hay chỉ một số nhóm?
3. **Hàng ghi "Liên hệ"** (phần lớn bảng Hikvision): vẫn đăng với giá "Liên hệ" hay bỏ qua?
4. **Ai nhập hằng tháng**: người chạy lệnh được, hay nhân viên văn phòng (cần trang trong admin)?
5. **Quy ước tên sản phẩm**: ví dụ "Camera Wifi IMOU Ranger 2 IPC-A32EP-L 3MP"?
