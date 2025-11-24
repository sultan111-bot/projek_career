(function () {
  "use strict";

  // ===== GUARD: Deteksi halaman konsultasi_approval.php
  const isApprovalPage = !!document.querySelector('.tab-navigation');
  
  if (isApprovalPage) {
    console.log('â„¹ï¸ Konsultasi Approval page detected - using scoped handlers');
  }

  // ===== Utils
  function $(sel, root)  { return (root || document).querySelector(sel); }
  function $$(sel, root) { return Array.from((root || document).querySelectorAll(sel)); }
  function debounce(fn, wait){ let t; return (...a)=>{ clearTimeout(t); t=setTimeout(()=>fn(...a), wait); }; }

  // ===== Toast
  function showNotification(message, type) {
    var el = document.createElement('div');
    el.className = 'notification';
    el.innerHTML =
      '<div class="notification-content">' +
        '<i class="fas ' + (type==='success' ? 'fa-check-circle' : (type==='error' ? 'fa-exclamation-circle' : 'fa-info-circle')) + '"></i>' +
        '<span>' + message + '</span>' +
      '</div>';
    el.style.cssText = 'position:fixed;top:20px;right:20px;z-index:1000;padding:1rem 1.5rem;border-radius:12px;color:#fff;font-weight:500;'
      + 'box-shadow:0 8px 32px rgba(0,0,0,.2);transform:translateX(400px);transition:all .3s cubic-bezier(.4,0,.2,1);max-width:350px;backdrop-filter:blur(10px);';
    el.style.background = (type==='success') ? 'linear-gradient(135deg,#10b981,#059669)'
                        : (type==='error')   ? 'linear-gradient(135deg,#ef4444,#dc2626)'
                                             : 'linear-gradient(135deg,#3b82f6,#2563eb)';
    document.body.appendChild(el);
    requestAnimationFrame(function(){ el.style.transform='translateX(0)'; });
    setTimeout(function(){ el.style.transform='translateX(400px)'; setTimeout(function(){ if(el&&el.parentNode) el.parentNode.removeChild(el); }, 300); }, 5000);
    el.addEventListener('click', function(){ el.style.transform='translateX(400px)'; setTimeout(function(){ if(el&&el.parentNode) el.parentNode.removeChild(el); }, 300); });
  }
  window.__toast = showNotification;

  // ===== Highlight item aktif di sidebar
  (function initCurrent() {
    var currentPath = window.location.pathname;
    $$('#sidebarNav .dropdown-item').forEach(function(item){
      var href = item.getAttribute('href');
      if (href && currentPath.indexOf(href) !== -1) {
        item.style.background = 'rgba(102,126,234,.15)';
        item.style.color = '#4f46e5';
        var dd = item.closest('.dropdown');
        if (dd) {
          dd.classList.add('active');
          var t = dd.querySelector('.dropdown-toggle');
          if (t) t.classList.add('active');
        }
      }
    });
  })();

  // ===== Sidebar dropdowns + Summary cards
  (function wireSidebar(){
    var sidebar = $('#sidebarNav');
    if (!sidebar) return;

    function closeAll() {
      $$('#sidebarNav .dropdown.active').forEach(function(dd){
        dd.classList.remove('active');
        var t = dd.querySelector('.dropdown-toggle');
        if (t) t.classList.remove('active');
      });
    }

    // Anti auto-close: flag untuk satu tick event
    let suppressClose = false;

    // Toggle dropdown (klik di sidebar)
    sidebar.addEventListener('click', function(e){
      var toggle = e.target.closest('.dropdown-toggle');
      if (!toggle || !sidebar.contains(toggle)) return;
      e.preventDefault();
      e.stopPropagation();
      var dd = toggle.closest('.dropdown');
      var was = dd.classList.contains('active');
      closeAll();
      if (!was) { dd.classList.add('active'); toggle.classList.add('active'); }
    });

    // ===== FIXED: Conditional document click handler
    // HANYA aktif jika BUKAN di halaman approval
    if (!isApprovalPage) {
      document.addEventListener('click', function(e){
        if (suppressClose) { suppressClose = false; return; }
        if (!e.target.closest('#sidebarNav')) closeAll();
      });
    } else {
      // Di halaman approval, gunakan handler yang lebih spesifik
      // Hanya tutup dropdown jika klik di area main-content (bukan modal/tab)
      document.addEventListener('click', function(e){
        if (suppressClose) { suppressClose = false; return; }
        
        // Jangan tutup jika klik di sidebar, modal, atau tab navigation
        if (e.target.closest('#sidebarNav') || 
            e.target.closest('.modal') || 
            e.target.closest('.tab-navigation')) {
          return;
        }
        
        // Tutup dropdown jika klik di area lain
        if (e.target.closest('.main-content')) {
          closeAll();
        }
      });
    }

    // Summary cards => buka dropdown target
    var map = {
      'semua_career.php': 'Pengelolaan Konten',
      'semua_event.php' : 'Pengelolaan Konten',
      'semua_berita.php': 'Pengelolaan Konten',
      'semua_video.php' : 'Pengelolaan Konten'
    };

    $$('.summary .card-link').forEach(function(card){
      var href = card.getAttribute('href') || '';
      var key = Object.keys(map).find(function(k){ return href.indexOf(k) !== -1; });
      if (!key) return;

      card.style.cursor = 'pointer';
      card.addEventListener('click', function(e){
        e.preventDefault();
        e.stopPropagation();
        suppressClose = true;
        setTimeout(function(){ suppressClose = false; }, 0);

        closeAll();

        var targetText = map[key];
        var targetDD = $$('#sidebarNav .dropdown').find(function(dd){
          var label = dd.querySelector('.dropdown-toggle span');
          return label && label.textContent.trim() === targetText;
        });
        if (targetDD) {
          targetDD.classList.add('active');
          var t = targetDD.querySelector('.dropdown-toggle');
          if (t) t.classList.add('active');
          setTimeout(function(){ targetDD.scrollIntoView({ behavior:'smooth', block:'nearest' }); }, 50);
        }
      });
    });

    // Mobile: auto close on scroll & Esc
    var isMobile = window.innerWidth <= 768;
    var main = $('.main-content');
    if (isMobile && main) main.addEventListener('scroll', debounce(closeAll, 100), { passive:true });
    
    // ESC key handler
    document.addEventListener('keydown', function(e){ 
      if (e.key === 'Escape') closeAll(); 
    });
  })();

  // ===== Export button
  (function setupExport(){
    var btn = document.getElementById('regenExcel');
    if (!btn) return;
    btn.addEventListener('click', async function(){
      var originalContent = btn.innerHTML;
      var originalClass   = btn.className;
      try {
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memperbarui...';
        btn.classList.add('loading');
        btn.disabled = true;

        // Note: Token harus diganti sesuai dengan sistem
        var response = await fetch('export_excel_save.php?token=' + encodeURIComponent(window.EXPORT_SECRET || ''));
        var result   = await response.text();

        if (response.ok && result.indexOf('SAVED:') === 0) {
          btn.innerHTML = '<i class="fas fa-check"></i> Berhasil Diperbarui!';
          btn.style.background = 'linear-gradient(135deg,#10b981,#059669)';
          showNotification('Excel berhasil diperbarui!', 'success');
          setTimeout(function(){ location.reload(); }, 2000);
        } else {
          throw new Error(result.replace('ERROR: ', '') || 'Gagal menyimpan file');
        }
      } catch (err) {
        btn.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Gagal';
        btn.style.background = 'linear-gradient(135deg,#ef4444,#dc2626)';
        showNotification('Gagal memperbarui: ' + (err && err.message ? err.message : 'Kesalahan tidak diketahui'), 'error');
        setTimeout(function(){
          btn.innerHTML = originalContent;
          btn.className = originalClass;
          btn.style.background = '';
          btn.disabled = false;
        }, 3000);
      }
    });
  })();

  // ===== Fade-in animations
  (function fadeIn(){
    var obs = new IntersectionObserver(function(entries){
      entries.forEach(function(en){
        if (en.isIntersecting) {
          en.target.style.opacity = '1';
          en.target.style.transform = 'translateY(0)';
        }
      });
    }, {threshold:.1, rootMargin:'0px 0px -50px 0px'});

    $$('.fade-in').forEach(function(el){
      el.style.opacity = '0';
      el.style.transform = 'translateY(20px)';
      el.style.transition = 'all .6s cubic-bezier(.4,0,.2,1)';
      obs.observe(el);
    });
  })();

  // ===== Highlight Dashboard button
  (function markDashboardActive(){
    var btn = document.getElementById('goDashboard');
    if (!btn) return;
    var path = location.pathname || "";
    if (path.indexOf('dashboard.php') !== -1 || /\/admin\/?$/.test(path)) {
      btn.classList.add('active');
    }
  })();

  // ===== Tab Navigation Handler (khusus untuk konsultasi_approval.php)
  (function setupTabs(){
    if (!isApprovalPage) return; // Skip jika bukan halaman approval
    
    var tabBtns = $$('.tab-btn');
    if (tabBtns.length === 0) return;

    tabBtns.forEach(function(btn){
      btn.addEventListener('click', function(e){
        e.preventDefault();
        e.stopPropagation();
        
        var targetTab = this.dataset.tab;
        if (!targetTab) return;

        // Update URL dengan tab parameter
        var url = new URL(window.location);
        url.searchParams.set('tab', targetTab);
        window.location.href = url.toString();
      });
    });

    // Debug log untuk active tab
    var activeTab = $('.tab-content.active');
    if (activeTab) {
      console.log('âœ… Active tab:', activeTab.id);
      var table = activeTab.querySelector('.data-table');
      if (table) {
        console.log('âœ… Table found, rows:', table.querySelectorAll('tbody tr').length);
      }
    }
  })();

})();