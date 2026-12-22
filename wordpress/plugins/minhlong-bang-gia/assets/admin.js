/* Trang "Nhập bảng giá": gọi web xử lý từng lô cho tới khi xong, hiện tiến độ. */
(function () {
  'use strict';

  // Ô tìm trong bảng "Toàn bộ sản phẩm trong file"
  document.querySelectorAll('input[data-loc]').forEach(function (o) {
    var bang = document.querySelector(o.dataset.loc);
    if (!bang) return;
    o.addEventListener('input', function () {
      var q = o.value.trim().toLowerCase();
      bang.querySelectorAll('tbody tr').forEach(function (tr) {
        tr.hidden = q !== '' && tr.textContent.toLowerCase().indexOf(q) === -1;
      });
    });
  });

  // Bấm ô số → mở phần chi tiết bên dưới (ô nhãn: lọc sẵn bảng toàn bộ sản phẩm)
  document.querySelectorAll('a.ml-bg-o').forEach(function (a) {
    a.addEventListener('click', function (e) {
      var dich = document.querySelector(a.getAttribute('href'));
      if (!dich) return;
      e.preventDefault();
      dich.open = true;
      if (a.dataset.tim !== undefined) {
        var o = dich.querySelector('input[data-loc]');
        if (o) {
          o.value = a.dataset.tim;
          o.dispatchEvent(new Event('input'));
        }
      }
      dich.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });

  var khung = document.getElementById('ml-bg-chay');
  if (!khung || typeof mlBg === 'undefined') return;

  var nut = document.getElementById('ml-bg-bat-dau');
  var tienDo = khung.querySelector('.ml-bg-tien-do');
  var thanh = khung.querySelector('.ml-bg-thanh span');
  var trangThai = khung.querySelector('.ml-bg-trang-thai');
  var anh = document.getElementById('ml-bg-anh');
  var loiLienTiep = 0;
  var dangChay = false;

  function goi() {
    var du = new FormData();
    du.append('action', 'ml_bg_buoc');
    du.append('nonce', mlBg.nonce);
    du.append('lan', khung.dataset.lan);
    if (anh && anh.checked) du.append('anh_hik', '1');

    fetch(mlBg.ajax, { method: 'POST', body: du, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (kq) {
        if (!kq.success) throw new Error(kq.data || 'Lỗi không rõ');
        loiLienTiep = 0;
        var d = kq.data;
        thanh.style.width = d.phan_tram + '%';
        trangThai.textContent = d.thong_diep + ' (' + d.phan_tram + '%)';
        if (d.xong) {
          trangThai.textContent = 'Đã nhập xong. Đang mở kết quả…';
          window.onbeforeunload = null;
          setTimeout(function () { location.reload(); }, 800);
          return;
        }
        goi();
      })
      .catch(function (e) {
        // Lỗi mạng / host chậm: tự thử lại vài lần, sau đó cho người dùng bấm "Tiếp tục"
        loiLienTiep++;
        if (loiLienTiep <= 3) {
          trangThai.textContent = 'Gặp lỗi, thử lại lần ' + loiLienTiep + '… (' + e.message + ')';
          setTimeout(goi, 3000 * loiLienTiep);
          return;
        }
        dangChay = false;
        window.onbeforeunload = null;
        trangThai.textContent = e.message;
        nut.disabled = false;
        nut.textContent = 'Tiếp tục nhập';
        nut.hidden = false;
      });
  }

  nut.addEventListener('click', function (e) {
    e.preventDefault();
    if (dangChay) return;
    dangChay = true;
    loiLienTiep = 0;
    nut.disabled = true;
    nut.hidden = true;
    if (anh) anh.disabled = true;
    tienDo.hidden = false;
    window.onbeforeunload = function () { return 'Đang nhập bảng giá, rời trang sẽ tạm dừng.'; };
    goi();
  });
})();
