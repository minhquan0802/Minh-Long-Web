/* Minh Long theme — menu điện thoại, banner tự chạy, nút lên đầu trang */
(function () {
  'use strict';

  // Menu trên điện thoại
  var toggle = document.querySelector('.ml-menu-toggle');
  var nav = document.getElementById('ml-nav');
  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      var open = nav.classList.toggle('is-open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      document.body.classList.toggle('ml-nav-open', open);
    });
  }

  // Đầu trang ghim (xem .ml-sticky trong style.css)
  var sticky = document.querySelector('.ml-sticky');
  var header = document.querySelector('.ml-header');
  if (sticky && header) {
    var wide = window.matchMedia('(min-width: 1200px)');
    var onScroll = function () {
      if (wide.matches) {
        // Máy tính: khối logo đã trôi khỏi màn hình → hiện ô tìm kiếm trong thanh menu
        var bar = document.getElementById('wpadminbar');
        var offset = bar && getComputedStyle(bar).position === 'fixed' ? bar.offsetHeight : 0;
        sticky.classList.toggle('is-stuck', header.getBoundingClientRect().bottom <= offset);
        return;
      }
      // Màn hình nhỏ: cả khối ghim và co lại. Ngưỡng bật/tắt khác nhau để
      // không nháy qua lại khi đầu trang co lại làm trang dịch lên
      var y = window.scrollY;
      if (y > 160) sticky.classList.add('is-stuck');
      else if (y < 40) sticky.classList.remove('is-stuck');
    };
    if (wide.addEventListener) wide.addEventListener('change', onScroll);
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }

  // Menu con trên điện thoại: thêm nút mũi tên để mở / đóng (CSS chỉ hiện nút ở màn hình nhỏ)
  document.querySelectorAll('.ml-menu .menu-item-has-children, .ml-cat-dropdown > li.has-children').forEach(function (li) {
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'ml-sub-toggle';
    btn.setAttribute('aria-expanded', 'false');
    btn.setAttribute('aria-label', 'Mở menu con: ' + li.querySelector('a').textContent.trim());
    btn.innerHTML = '<svg class="ml-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
    btn.addEventListener('click', function () {
      var open = li.classList.toggle('is-open');
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    li.insertBefore(btn, li.querySelector('a').nextSibling);
  });

  // Nút "Danh mục sản phẩm" (bấm để mở trên điện thoại / bàn phím)
  var catBtn = document.querySelector('.ml-cat-toggle');
  if (catBtn) {
    catBtn.addEventListener('click', function () {
      var wrap = catBtn.parentElement;
      var open = wrap.classList.toggle('is-open');
      catBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', function (e) {
      if (!catBtn.parentElement.contains(e.target)) {
        catBtn.parentElement.classList.remove('is-open');
        catBtn.setAttribute('aria-expanded', 'false');
      }
    });
  }

  // Banner trang chủ: tự chuyển 6 giây, dừng khi rê chuột
  var hero = document.querySelector('.ml-hero');
  if (hero) {
    var slides = hero.querySelectorAll('.ml-hero-slide');
    var dots = hero.querySelectorAll('.ml-hero-dots button');
    var idx = 0;
    var timer = null;
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var show = function (i) {
      idx = (i + slides.length) % slides.length;
      slides.forEach(function (s, k) { s.classList.toggle('is-active', k === idx); });
      dots.forEach(function (d, k) { d.classList.toggle('is-active', k === idx); });
    };
    var start = function () {
      if (reduce || slides.length < 2) return;
      stop();
      timer = setInterval(function () { show(idx + 1); }, 6000);
    };
    var stop = function () { if (timer) clearInterval(timer); };
    dots.forEach(function (d, k) { d.addEventListener('click', function () { show(k); start(); }); });
    hero.addEventListener('mouseenter', stop);
    hero.addEventListener('mouseleave', start);
    start();
  }

  // Nút Zalo ở sản phẩm: Zalo không cho điền sẵn tin nhắn qua link,
  // nên copy sẵn thông tin sản phẩm rồi mở Zalo để khách dán vào khung chat
  var toastTimer = null;
  var toast = function (text) {
    var el = document.querySelector('.ml-toast');
    if (!el) {
      el = document.createElement('div');
      el.className = 'ml-toast';
      el.setAttribute('role', 'status');
      document.body.appendChild(el);
    }
    el.textContent = text;
    el.classList.add('is-visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.classList.remove('is-visible'); }, 6000);
  };
  var copyText = function (text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }
    // Trình duyệt cũ / không phải https
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    var ok = false;
    try { ok = document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
    return ok ? Promise.resolve() : Promise.reject();
  };
  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('[data-ml-zalo-msg]') : null;
    if (!btn) return;
    copyText(btn.getAttribute('data-ml-zalo-msg')).then(function () {
      toast('Đã copy thông tin sản phẩm. Dán vào khung chat Zalo (giữ ô nhập → Dán, hoặc Ctrl+V) rồi gửi.');
    }, function () {});
  });

  // Nút lên đầu trang
  var top = document.querySelector('.ml-to-top');
  if (top) {
    window.addEventListener('scroll', function () {
      top.classList.toggle('is-visible', window.scrollY > 600);
    }, { passive: true });
    top.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });
  }
})();

/* Ô tìm kiếm: đang ở trang kết quả tìm mà bấm dấu × (xoá chữ) → quay về danh sách sản phẩm,
   giữ bộ lọc đang chọn. Trang khác: × chỉ xoá chữ như mặc định của trình duyệt. */
(function () {
  'use strict';
  if (!new URLSearchParams(location.search).has('s')) return;
  document.querySelectorAll('input[type="search"][name="s"]').forEach(function (o) {
    o.addEventListener('search', function () {
      if (o.value !== '') return;   // Enter khi còn chữ: để form tìm như thường
      var u = new URL(typeof mlTrangSanPham === 'string' ? mlTrangSanPham : '/?post_type=product', location.href);
      new URLSearchParams(location.search).forEach(function (v, k) {   // giữ bộ lọc (loại, giá, hãng…)
        if (k !== 's' && k !== 'paged' && k !== 'post_type') u.searchParams.set(k, v);
      });
      location.href = u.toString();
    });
  });

})();

/* Trang danh mục trên điện thoại: nút "Bộ lọc" mở cột lọc dạng ngăn trượt */
(function () {
  'use strict';
  var loc = document.getElementById('ml-loc');
  var nutLoc = document.querySelector('.ml-nut-loc');
  var nutNoi = document.querySelector('.ml-nut-loc-noi');
  if (!loc || !nutLoc) return;
  var nen = null, moTu = nutLoc;
  var dongLoc = function () {
    if (!loc.classList.contains('is-open')) return;
    loc.classList.remove('is-open');
    document.documentElement.classList.remove('ml-loc-mo');
    nutLoc.setAttribute('aria-expanded', 'false');
    if (nen) { nen.remove(); nen = null; }
    moTu.focus({ preventScroll: true });
  };
  var moLoc = function (ev) {
    moTu = ev.currentTarget;
    loc.classList.add('is-open');
    document.documentElement.classList.add('ml-loc-mo');
    nutLoc.setAttribute('aria-expanded', 'true');
    nen = document.createElement('div');
    nen.className = 'ml-loc-nen';
    nen.addEventListener('click', dongLoc);
    document.body.appendChild(nen);
    var dong = loc.querySelector('.ml-loc-dong');
    if (dong) dong.focus();
  };
  nutLoc.addEventListener('click', moLoc);
  loc.querySelector('.ml-loc-dong').addEventListener('click', dongLoc);
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') dongLoc(); });
  window.addEventListener('pageshow', dongLoc);   // quay lại trang bằng nút Back: ngăn đóng sẵn

  // Nút tròn nổi: chỉ hiện khi nút "Bộ lọc" đã trôi lên khỏi màn hình
  if (nutNoi) {
    nutNoi.addEventListener('click', moLoc);
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(function (e) {
        nutNoi.classList.toggle('is-visible', !e[0].isIntersecting && e[0].boundingClientRect.top < 0);
      }).observe(nutLoc);
    }
  }
})();
