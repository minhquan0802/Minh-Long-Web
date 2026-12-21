# Hướng dẫn viết mô tả sản phẩm (Minh Long)

> **Tạm dừng (21/12/2026):** khách chọn chỉ dùng thông số kỹ thuật trong Excel làm mô tả.
> Hướng dẫn và lệnh `wp ml-gia mo-ta` giữ lại để dùng sau nếu cần (52 bài nháp trong `excel/mo-ta/viet/`, chưa gắn lên web).

Dùng cho tab "Mô tả sản phẩm". Mẫu tham khảo: kiểu bài giới thiệu trên các web bán camera Việt Nam —
đoạn mở đầu nêu tên sản phẩm in đậm, vài mục tiêu đề H2 theo tính năng, câu chữ tự nhiên.

## Nguồn (chỉ dùng thông tin có trong nguồn)

Mỗi sản phẩm trong `excel/mo-ta/nguon.json` có:
- `ten`, `hang`, `ma`, `danh_muc`, `gia` (null = "Liên hệ"), `dong_san_pham`
- `dong_dau` + `thong_so_excel`: thông số tiếng Việt từ bảng giá nhà phân phối
- `tinh_nang_hang`: tính năng nổi bật trên trang chính hãng (Hikvision: tiếng Anh; IMOU: tiếng Việt)
- `link_hang`: trang sản phẩm chính hãng (web tự hiện link, không cần chèn vào bài)

**Tuyệt đối không bịa**: không thêm con số, chuẩn, tính năng, góc nhìn, khoảng cách… không có trong nguồn.
Nguồn mâu thuẫn → theo `thong_so_excel` (bảng giá nhà phân phối tại Việt Nam). Không nói về giá, khuyến mãi, tồn kho.

## Cấu trúc (HTML, không có <h1>, không có phần "Thông số kỹ thuật" — web tự nối vào cuối)

1. `<p>` mở đầu 2–3 câu: sản phẩm dành cho ai / chỗ nào, tên đầy đủ in đậm `<strong>Tên sản phẩm</strong>`
   (đúng `ten`), điểm mạnh chính.
2. 2–3 mục `<h2>` theo nhóm tính năng nổi bật có trong nguồn (vd. "Độ phân giải 4MP, ảnh màu ban đêm",
   "Phát hiện người và phương tiện bằng AI", "Lắp đặt linh hoạt, bền bỉ ngoài trời"); mỗi mục 1–2 đoạn `<p>`,
   có thể kèm `<ul>` ngắn. Thuật ngữ quen thuộc giữ tiếng Anh: H.265+, PoE, ColorVu, AcuSense, IP67, ONVIF, Wi-Fi.
3. Đoạn kết 1–2 câu gợi ý dùng kèm, có **một** link nội bộ tới danh mục liên quan (đường dẫn tương đối):
   - camera IP → `<a href="/danh-muc-san-pham/dau-ghi-hinh/dau-ghi-nvr/">đầu ghi NVR</a>`, switch PoE
     `/danh-muc-san-pham/thiet-bi-mang/switch/`
   - camera TVI → `/danh-muc-san-pham/dau-ghi-hinh/dau-ghi-dvr/`
   - đầu ghi → `/danh-muc-san-pham/camera-quan-sat/camera-ip/` (NVR) hoặc `…/camera-tvi/` (DVR)
   - camera wifi → thẻ nhớ `/danh-muc-san-pham/phu-kien/the-nho/`
   - switch / router / wifi → camera IP; phụ kiện → danh mục camera chính
   - gợi ý khảo sát / lắp đặt: `/lien-he/`

## Văn phong

- Tiếng Việt tự nhiên, rõ ràng, chuyên nghiệp; xưng "Minh Long" khi cần, không "chúng tôi" lặp lại.
- Không sáo rỗng ("tuyệt vời", "đỉnh cao", "số 1"), không hứa hẹn ngoài nguồn.
- Độ dài: 150–300 chữ; sản phẩm ít thông tin (phụ kiện, cáp, nguồn, thẻ nhớ) 60–120 chữ, có thể chỉ 1 mục H2.
- Các sản phẩm cùng dòng (vd. 3MP / 5MP) không chép y nguyên nhau: đổi góc mở bài và cách diễn đạt.
- Chỉ dùng thẻ: p, h2, h3, ul, li, strong, a.

## Gắn vào web

```bash
MSYS_NO_PATHCONV=1 docker compose run --rm cli php -d memory_limit=1024M /usr/local/bin/wp ml-gia mo-ta /excel/mo-ta
```
Mỗi bài là file `excel/mo-ta/viet/<mã>.html` (ký tự "/" trong mã đổi thành "_"). Mô tả đã sửa tay trong admin
không bị ghi đè (trừ khi thêm `--ghi-de`); lần nhập bảng giá sau cũng không thay bài viết bằng danh sách thông số.
