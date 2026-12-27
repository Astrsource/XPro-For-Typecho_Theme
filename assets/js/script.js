/**
 * XPro Theme — 高性能原生 JavaScript 核心
 * 模块化设计 | Lighthouse 优化 | 低带宽友好
 */

// ============================================================
// 1. 工具对象
// ============================================================
const Utils = {
  $(selector, context = document) {
    return context.querySelector(selector);
  },

  $$(selector, context = document) {
    return Array.from(context.querySelectorAll(selector));
  },

  on(element, event, handler, options = false) {
    element.addEventListener(event, handler, options);
  },

  off(element, event, handler, options = false) {
    element.removeEventListener(event, handler, options);
  },

  once(element, event, handler) {
    element.addEventListener(event, handler, { once: true });
  },

  create(tag, attrs = {}, text = '') {
    const el = document.createElement(tag);
    Object.entries(attrs).forEach(([k, v]) => {
      if (k === 'className') el.className = v;
      else if (k === 'dataset') Object.assign(el.dataset, v);
      else el.setAttribute(k, v);
    });
    if (text) el.textContent = text;
    return el;
  },

  formatCount(n) {
    return n >= 1000 ? (n / 1000).toFixed(1).replace(/\.0$/, '') + 'K' : String(n);
  },

  parseCount(text) {
    text = String(text).trim();
    return text.includes('K') ? Math.round(parseFloat(text) * 1000) : parseInt(text, 10) || 0;
  },

  getCurrentTheme() {
    const stored = localStorage.getItem('theme');
    if (stored === 'dark' || stored === 'light') return stored;
    if (window.matchMedia?.('(prefers-color-scheme: dark)').matches) return 'dark';
    return 'light';
  },

  prefersReducedMotion() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  }
};

// ============================================================
// 2. 主题管理器（含 Fancybox 主题同步）
// ============================================================
const ThemeManager = {
  KEY: 'theme',
  html: document.documentElement,
  sunIcon: null,
  moonIcon: null,
  /**
   * 初始化：绑定事件、同步图标状态、初始化 Fancybox 主题
   */
  init() {
    this.sunIcon = Utils.$('#theme-sun');
    this.moonIcon = Utils.$('#theme-moon');
    this._bindEvents();
    this._syncFancybox();
    // 根据当前主题显示对应图标
    const current = this.html.getAttribute('data-theme') || Utils.getCurrentTheme();
    if (this.sunIcon) this.sunIcon.classList.toggle('hidden', current === 'dark');
    if (this.moonIcon) this.moonIcon.classList.toggle('hidden', current !== 'dark');
  },
  /**
   * 绑定主题切换按钮和系统主题变化监听
   */
  _bindEvents() {
    const toggle = Utils.$('#theme-toggle');
    if (toggle) {
      Utils.on(toggle, 'click', () => this.toggle(), { passive: true });
    }
    // 监听系统主题变化（仅在用户未手动设置时自动切换）
    const mq = window.matchMedia('(prefers-color-scheme: dark)');
    const handler = (e) => {
      if (!localStorage.getItem(this.KEY)) {
        this.apply(e.matches ? 'dark' : 'light', false);
      }
    };
    if (mq.addEventListener) {
      mq.addEventListener('change', handler);
    } else if (mq.addListener) {
      mq.addListener(handler); // 兼容旧版 Safari
    }
    // 跨标签页主题同步：监听其他标签页的主题变更
    Utils.on(window, 'storage', (e) => {
      if (e.key === this.KEY) {
        const newTheme = e.newValue;
        if (newTheme === 'dark' || newTheme === 'light') {
          this.apply(newTheme, false);
        }
      }
    });
  },
  /**
   * 应用主题并可选保存到 localStorage
   * @param {string} theme - 'dark' | 'light'
   * @param {boolean} save - 是否写入 localStorage
   */
  apply(theme, save = true) {
    this.html.setAttribute('data-theme', theme);
    if (this.sunIcon) this.sunIcon.classList.toggle('hidden', theme === 'dark');
    if (this.moonIcon) this.moonIcon.classList.toggle('hidden', theme !== 'dark');
    if (save) localStorage.setItem(this.KEY, theme);
    this._syncFancybox();
  },
  /**
   * 切换主题（dark <-> light）
   */
  toggle() {
    const current = this.html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    this.apply(current, true);
  },
  /**
   * 同步 Fancybox 主题（销毁旧实例并重建）
   * 确保 Fancybox 弹窗与页面主题一致
   */
  _syncFancybox() {
    if (typeof window.Fancybox !== 'undefined') {
      requestAnimationFrame(() => {
        const theme = this.html.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
        // 销毁所有现有 Fancybox 实例（兼容 Fancybox 5 的 getInstances 与 Fancybox 6 的 getInstance）
        if (window.Fancybox.getInstances) {
          window.Fancybox.getInstances().forEach(inst => inst.destroy());
        } else if (typeof window.Fancybox.getInstance === 'function') {
          let inst;
          while ((inst = window.Fancybox.getInstance())) {
            inst.destroy();
          }
        }
        this._initFancybox(theme);
      });
    }
  },
  /**
   * 生成 Fancybox 默认配置（普通图片绑定的与 Live Photo 灯箱共用）
   * @param {string} theme - 'dark' | 'light'
   */
  _fancyboxOptions(theme) {
    return {
      theme,
      loop: true,
      Image: { protect: true },
      Carousel: {
        Toolbar: {
          display: {
            left: ['counter'],
            middle: ['zoomIn', 'zoomOut', 'toggle1to1', 'rotateCCW', 'rotateCW', 'flipX', 'flipY'],
            right: ['autoplay', 'download', 'slideshow', 'thumbs', 'close']
          }
        },
        Thumbs: {
          type: 'classic',
          showOnStart: false,
          Carousel: {
            vertical: true,
            center: function(ref) {
              return ref.getTotalSlideDim() > ref.getViewportDim();
            }
          }
        }
      },
      Slideshow: { timeout: 5000 }
    };
  },
  /**
   * 初始化 Fancybox 配置
   * @param {string} theme - 'dark' | 'light'
   */
  _initFancybox(theme) {
    window.Fancybox.bind('[data-fancybox]', this._fancyboxOptions(theme));
  }
};

// ============================================================
// 2.4 外观管理器（游客自定义站点颜色 / 站点布局）
// ============================================================
const AppearanceManager = {
  COLOR_KEY: 'xpro_site_color',
  LAYOUT_KEY: 'xpro_site_layout',
  COLORS: ['blue', 'pink', 'green', 'purple', 'orange', 'yellow'],
  LAYOUTS: ['boxed', 'boxed-float', 'full'],
  _bound: false,
  html: document.documentElement,

  init() {
    const toggle = Utils.$('#appearance-toggle');
    if (!toggle) return;
    this._syncActive();
    if (this._bound) return;
    this._bound = true;
    Utils.on(toggle, 'click', (e) => {
      e.stopPropagation();
      this.toggle();
    });
    Utils.on(document, 'click', (e) => {
      const colorBtn = e.target.closest('[data-appearance-color]');
      if (colorBtn) {
        this.applyColor(colorBtn.getAttribute('data-appearance-color'), true);
        return;
      }
      const layoutBtn = e.target.closest('[data-appearance-layout]');
      if (layoutBtn) {
        this.applyLayout(layoutBtn.getAttribute('data-appearance-layout'), true);
        return;
      }
      if (!e.target.closest('.appearance-control')) {
        this.close();
      }
    });
    Utils.on(document, 'keydown', (e) => {
      if (e.key === 'Escape') this.close();
    });
    Utils.on(window, 'storage', (e) => {
      if (e.key === this.COLOR_KEY && this.COLORS.indexOf(e.newValue) !== -1) {
        this.applyColor(e.newValue, false);
      }
      if (e.key === this.LAYOUT_KEY && this.LAYOUTS.indexOf(e.newValue) !== -1) {
        this.applyLayout(e.newValue, false);
      }
    });
  },

  toggle() {
    const panel = Utils.$('.appearance-panel');
    const toggle = Utils.$('#appearance-toggle');
    if (!panel) return;
    const open = !panel.classList.contains('open');
    panel.classList.toggle('open', open);
    panel.toggleAttribute('inert', !open);
    panel.setAttribute('aria-hidden', open ? 'false' : 'true');
    if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  },

  close() {
    const panel = Utils.$('.appearance-panel');
    const toggle = Utils.$('#appearance-toggle');
    if (panel) {
      panel.classList.remove('open');
      panel.setAttribute('inert', '');
      panel.setAttribute('aria-hidden', 'true');
    }
    if (toggle) toggle.setAttribute('aria-expanded', 'false');
  },

  applyColor(color, save) {
    if (this.COLORS.indexOf(color) === -1) return;
    this.html.setAttribute('theme-color', color);
    if (save) {
      try { localStorage.setItem(this.COLOR_KEY, color); } catch (e) {}
    }
    this._syncActive();
  },

  applyLayout(layout, save) {
    if (this.LAYOUTS.indexOf(layout) === -1) return;
    this.html.setAttribute('data-layout', layout);
    if (save) {
      try { localStorage.setItem(this.LAYOUT_KEY, layout); } catch (e) {}
    }
    this._syncActive();
  },

  _syncActive() {
    const color = this.html.getAttribute('theme-color') || '';
    const layout = this.html.getAttribute('data-layout') || '';
    Utils.$$('[data-appearance-color]').forEach((btn) => {
      const active = btn.getAttribute('data-appearance-color') === color;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-checked', active ? 'true' : 'false');
    });
    Utils.$$('[data-appearance-layout]').forEach((btn) => {
      const active = btn.getAttribute('data-appearance-layout') === layout;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-checked', active ? 'true' : 'false');
    });
  }
};

// ============================================================
// 2.5 Fancybox 管理器（延迟初始化 + 跨标签页主题同步监听）
// ============================================================
const FancyboxManager = {
  init() {
    // 使用 requestIdleCallback 延迟初始化，避免阻塞首屏
    if (typeof window.requestIdleCallback === 'function') {
      requestIdleCallback(() => this._setup(), { timeout: 2000 });
    } else {
      setTimeout(() => this._setup(), 100);
    }
  },
  _setup() {
    if (typeof window.Fancybox === 'undefined') {
      // Fancybox 尚未加载，等待 window.load
      Utils.once(window, 'load', () => this._setup());
      return;
    }
    // 监听其他标签页的主题切换（通过 storage 事件）同步 Fancybox
    Utils.on(window, 'storage', (e) => {
      if (e.key === 'theme') {
        ThemeManager._syncFancybox();
      }
    });
    ThemeManager._syncFancybox();
  }
};

// ============================================================
// 3. 滚动管理器（返回顶部）
// ============================================================
const ScrollManager = {
  btn: null,
  sentinel: null,

  init() {
    this.btn = Utils.$('#back-to-top');
    if (!this.btn) return;
    this.sentinel = Utils.create('div', {
      style: 'position:absolute;top:400px;left:0;width:1px;height:1px;visibility:hidden;pointer-events:none;'
    });
    document.body.appendChild(this.sentinel);
    const observer = new IntersectionObserver(
      (entries) => {
        entries.forEach(entry => {
          this.btn.classList.toggle('visible', !entry.isIntersecting);
        });
      },
      { rootMargin: '0px', threshold: 0 }
    );
    observer.observe(this.sentinel);
    Utils.on(this.btn, 'click', () => {
      window.scrollTo({ top: 0, behavior: Utils.prefersReducedMotion() ? 'auto' : 'smooth' });
    }, { passive: true });
  }
};

// ============================================================
// 4. 锚点平滑跳转管理器
// ============================================================
const AnchorManager = {
  init() {
    Utils.on(document, 'click', (e) => {
      const link = e.target.closest('a[href^="#"]');
      if (!link) return;
      const href = link.getAttribute('href');
      if (!href || href === '#') return;
      const target = document.getElementById(href.slice(1));
      if (!target) return;
      e.preventDefault();
      const offset = target.getBoundingClientRect().top + window.scrollY - 80;
      window.scrollTo({
        top: offset,
        behavior: Utils.prefersReducedMotion() ? 'auto' : 'smooth'
      });
    });
  }
};

// ============================================================
// 5. 个人资料卡片管理器（下拉菜单）
// ============================================================
const ProfileCardManager = {
  init() {
    this.card = Utils.$('#profile-card');
    this.dropdown = Utils.$('#profile-dropdown');
    if (!this.card) return;
    Utils.on(this.card, 'click', (e) => {
      if (e.target.closest('.dropdown-item')) return;
      this.toggle();
    });
    Utils.on(this.card, 'keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        this.toggle();
      } else if (e.key === 'Escape') {
        this.close();
      }
    });
    Utils.on(this.dropdown, 'click', (e) => {
      const item = e.target.closest('.dropdown-item');
      if (!item) return;
      // 登出交给服务端处理：链接指向 logoutUrl，由 /action/logout 删除登录 Cookie
      if (item.id === 'logout-btn' && typeof window.clearAuth === 'function') {
        // 兼容第三方登录状态清理（不影响服务端注销跳转）
        window.clearAuth();
      }
    });
    Utils.on(document, 'click', (e) => {
      if (this.card.classList.contains('open') && !e.target.closest('#profile-card')) {
        this.close();
      }
    });
  },

  toggle() {
    const isOpen = this.card.classList.contains('open');
    isOpen ? this.close() : this.open();
  },

  open() {
    this.card.classList.add('open');
    this.card.setAttribute('aria-expanded', 'true');
    setTimeout(() => {
      const firstItem = this.dropdown?.querySelector('.dropdown-item');
      firstItem?.focus();
    }, 100);
  },

  close() {
    this.card.classList.remove('open');
    this.card.setAttribute('aria-expanded', 'false');
  },

};

// ============================================================
// 6. 公告管理器
// ============================================================
const NoticeManager = {
  KEY: 'chirp_notice_closed_id',
  _bound: false,

  init() {
    // 事件委托：只绑定一次，PJAX 替换 DOM 后仍生效
    if (!this._bound) {
      this._bound = true;
      Utils.on(document, 'click', (e) => {
        const closeBtn = e.target.closest('.notice-close');
        if (!closeBtn) return;
        const notice = closeBtn.closest('.notice');
        if (!notice) return;
        const noticeId = notice.dataset.noticeId;
        if (!noticeId) return;
        this.close(notice, noticeId);
      });
    }

    // 每次 PJAX 后重新检查 cookie（公告在 #main-content 内会被替换）
    const notice = Utils.$('.notice');
    if (!notice) return;
    const noticeId = notice.dataset.noticeId;
    if (!noticeId) return;
    if (this._getCookie(this.KEY) === noticeId) {
      notice.style.display = 'none';
    }
  },

  close(notice, id) {
    notice.style.maxHeight = notice.scrollHeight + 'px';
    notice.style.transition = 'opacity 0.25s ease, transform 0.25s ease, max-height 0.25s ease, margin 0.25s ease, padding 0.25s ease, border-width 0.25s ease';
    requestAnimationFrame(() => {
      notice.style.opacity = '0';
      notice.style.transform = 'translateY(-8px)';
      notice.style.maxHeight = '0';
      notice.style.margin = '0';
      notice.style.padding = '0';
      notice.style.borderWidth = '0';
      notice.style.pointerEvents = 'none';
      notice.style.overflow = 'hidden';
    });
    setTimeout(() => {
      notice.style.display = 'none';
      this._setCookie(this.KEY, id, 7); // 7 天有效期
    }, 260);
  },

  _setCookie(name, value, days) {
    const expires = new Date(Date.now() + days * 864e5).toUTCString();
    document.cookie = `${name}=${encodeURIComponent(value)}; expires=${expires}; path=/; SameSite=Lax`;
  },

  _getCookie(name) {
    const match = document.cookie.match(
      new RegExp('(?:^|; )' + name.replace(/([.*+?^${}()|[\]\\])/g, '\\$1') + '=([^;]*)')
    );
    return match ? decodeURIComponent(match[1]) : null;
  }
};

// ============================================================
// 6.5 过期文章提醒管理器
// ============================================================
const ExpiredNoticeManager = {
  STORAGE_KEY: 'xpro_expired_notified_cids',
  _notice: null,
  _timer: null,
  _snackbar: null,

  init() {
    const notice = Utils.$('[data-expired-notice]');
    if (notice && notice === this._notice) return;
    // 切换页面后清理上一页可能残留的过期提醒定时器与 Snackbar
    this._clearPending();
    this._notice = notice || null;
    // 过期文章提示仅在文章页（post.php）生效，独立页面/其他页面不需要
    if (!notice || !notice.closest('[data-entry-type="post"]')) return;
    if (notice.dataset.notified === '1') return;
    notice.dataset.notified = '1';
    const cid = String(notice.dataset.expiredCid || '');
    if (cid !== '' && this._hasNotified(cid)) return;
    if (cid !== '') this._markNotified(cid);
    const message = notice.dataset.expiredMessage || '本文已多日未更新，内容可能已过时';
    this._timer = setTimeout(() => {
      this._timer = null;
      if (!notice.isConnected || !notice.closest('[data-entry-type="post"]')) return;
      if (typeof SnackbarManager !== 'undefined') {
        this._snackbar = SnackbarManager.show(message, 'warning', 4000) || null;
      }
    }, 600);
  },

  /** 页面切换前取消待展示的过期提醒并移除对应 Snackbar */
  reset() {
    this._clearPending();
    this._notice = null;
  },

  _clearPending() {
    if (this._timer) {
      clearTimeout(this._timer);
      this._timer = null;
    }
    if (this._snackbar) {
      if (typeof SnackbarManager !== 'undefined' && typeof SnackbarManager.dismiss === 'function') {
        SnackbarManager.dismiss(this._snackbar);
      } else if (this._snackbar.parentNode) {
        this._snackbar.parentNode.removeChild(this._snackbar);
      }
      this._snackbar = null;
    }
  },

  _getNotified() {
    try {
      const raw = localStorage.getItem(this.STORAGE_KEY);
      const parsed = raw ? JSON.parse(raw) : [];
      return Array.isArray(parsed) ? parsed : [];
    } catch (e) {
      return [];
    }
  },

  _hasNotified(cid) {
    return this._getNotified().indexOf(cid) !== -1;
  },

  _markNotified(cid) {
    try {
      const list = this._getNotified();
      if (list.indexOf(cid) !== -1) return;
      list.push(cid);
      if (list.length > 200) {
        list.splice(0, list.length - 200);
      }
      localStorage.setItem(this.STORAGE_KEY, JSON.stringify(list));
    } catch (e) {}
  }
};

// ============================================================
// 7. 移动端菜单管理器（左侧抽屉）
// ============================================================
const MobileMenuManager = {
  sidebar: null,
  openBtn: null,
  closeBtn: null,
  overlay: null,

  init() {
    this.sidebar = Utils.$('.site-navigation');
    this.openBtn = Utils.$('#menu-toggle');
    this.closeBtn = Utils.$('#menu-close');
    this.overlay = Utils.$('#overlay');
    if (!this.sidebar) return;
    if (this.openBtn) {
      Utils.on(this.openBtn, 'click', () => this.open(), { passive: true });
    }
    if (this.closeBtn) {
      Utils.on(this.closeBtn, 'click', () => this.close(), { passive: true });
    }
    if (this.overlay) {
      Utils.on(this.overlay, 'click', () => {
        if (this.sidebar.classList.contains('open')) this.close();
        if (Utils.$('.side-panel')?.classList.contains('open')) {
          SidePanelManager.close();
        }
      });
    }
    Utils.on(this.sidebar, 'click', (e) => {
      if (e.target.closest('a.nav-link')) this.close();
    });
  },

  open() {
    this.sidebar.classList.add('open');
    document.body.style.overflow = 'hidden';
    if (this.overlay) this.overlay.classList.add('active');
  },

  close() {
    this.sidebar.classList.remove('open');
    document.body.style.overflow = '';
    if (this.overlay) this.overlay.classList.remove('active');
  }
};

// ============================================================
// 8. 右侧边栏管理器
// ============================================================
const SidePanelManager = {
  init() {
    // 事件委托：PJAX 替换 .side-panel 后仍生效，避免旧节点引用失效
    Utils.on(document, 'click', (e) => {
      if (e.target.closest('#sidepanel-toggle')) {
        this.toggle();
        return;
      }
      if (e.target.closest('#sidepanel-close')) {
        this.close();
        return;
      }
      if (e.target.closest('.side-panel a')) {
        this.close();
      }
    });
  },

  panel() {
    return Utils.$('.side-panel');
  },

  toggle() {
    const panel = this.panel();
    if (!panel) return;
    panel.classList.contains('open') ? this.close() : this.open();
  },

  open() {
    const panel = this.panel();
    if (!panel) return;
    panel.classList.add('open');
    document.body.style.overflow = 'hidden';
    const overlay = Utils.$('#overlay');
    if (overlay) overlay.classList.add('active');
  },

  close() {
    const panel = this.panel();
    if (!panel) return;
    panel.classList.remove('open');
    document.body.style.overflow = '';
    const overlay = Utils.$('#overlay');
    if (overlay) overlay.classList.remove('active');
  }
};

// ============================================================
// 9. 搜索管理器
// ============================================================
const SearchManager = {
  KEY: 'chirp_search_history',
  MAX_HISTORY: 5,
  overlay: null,
  input: null,
  historyContainer: null,
  ghostTrigger: null,

  init() {
    // 侧边栏搜索框：事件委托，PJAX 替换侧边栏后依然生效
    Utils.on(document, 'keydown', (e) => {
      if (e.key !== 'Enter') return;
      const input = e.target.closest('.search-field-block .search-input');
      if (!input) return;
      e.preventDefault();
      const term = input.value.trim();
      if (!term) return;
      this.addHistory(term);
      this.doSearch(term);
    });

    this.overlay = Utils.$('#search-overlay');
    this.input = this.overlay?.querySelector('.search-input');
    this.historyContainer = Utils.$('.search-history');
    if (!this.overlay) return;
    Utils.on(document, 'click', (e) => {
      const target = e.target.closest('#search-toggle, #search-toggle-mobile');
      if (target) this.open();
    });
    const cancel = Utils.$('#search-cancel');
    if (cancel) {
      Utils.on(cancel, 'click', () => this.close(), { passive: true });
    }
    Utils.on(document, 'click', (e) => {
      const chip = e.target.closest('.search-chips .chip');
      if (chip) {
        const term = chip.textContent.trim();
        if (!term) return;
        this.input.value = term;
        this.addHistory(term);
        this.doSearch(term);
      }
    });
    Utils.on(document, 'click', (e) => {
      const chip = e.target.closest('.search-history .chip');
      if (!chip || e.target.closest('.history-delete')) return;
      const term = chip.dataset.term;
      if (term) {
        this.input.value = term;
        this.input.focus();
      }
    });
    Utils.on(document, 'click', (e) => {
      const delBtn = e.target.closest('.history-delete');
      if (!delBtn) return;
      e.stopPropagation();
      const term = delBtn.closest('.chip')?.dataset.term;
      if (term) this.removeHistory(term);
    });
    Utils.on(this.input, 'keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        const term = this.input.value.trim();
        if (!term) return;
        this.addHistory(term);
        this.doSearch(term);
      }
    });
  },

  /**
   * 获取/创建隐藏的 <a> 元素，用于触发 Swup PJAX 导航
   */
  ensureGhostTrigger() {
    if (this.ghostTrigger && document.body.contains(this.ghostTrigger)) {
      return this.ghostTrigger;
    }
    const ghost = Utils.create('a', {
      id: '__pjax_search_trigger',
      href: '/',
      'aria-hidden': 'true',
      tabindex: '-1',
      style: 'display:none;'
    });
    document.body.appendChild(ghost);
    this.ghostTrigger = ghost;
    return ghost;
  },

  /**
   * 执行搜索：
   * 1. 通过 sendBeacon 记录热搜值（失败不影响跳转）
   * 2. 通过隐藏 <a> 触发 Swup PJAX 导航到搜索结果页
   */
  doSearch(keyword) {
    keyword = (keyword || '').trim();
    if (!keyword) return;
    // 记录热搜值
    try {
      const recordUrl = '/?action=record&keyword=' + encodeURIComponent(keyword);
      if (navigator.sendBeacon) {
        navigator.sendBeacon(recordUrl);
      } else {
        fetch(recordUrl, { keepalive: true, method: 'GET' }).catch(() => {});
      }
    } catch (err) { /* 静默失败 */ }
    // 标记本次提交了搜索，关闭弹窗时预刷一次热搜列表
    window.__searchPendingRecord = true;
    // 走 Typecho 规范 search URL，避免 ?s=xxx 被 302 跳转丢 keyword
    const tpl = window.__searchUrlTpl || '/index.php/search/{keyword}/';
    const ghost = this.ensureGhostTrigger();
    ghost.href = tpl.replace('{keyword}', encodeURIComponent(keyword));
    ghost.click();
    // 关闭搜索弹窗
    this.close();
  },

  /**
   * 刷新热门搜索列表（PJAX 后或关闭弹窗时调用）
   */
  async refreshHotSearch() {
    const container = Utils.$('.search-chips');
    if (!container) return;
    try {
      const response = await fetch('/?action=hotSearchHTML&t=' + Date.now(), { cache: 'no-store' });
      if (!response.ok) return;
      const html = await response.text();
      container.innerHTML = html;
    } catch (err) {
      console.warn('[SearchManager] 刷新热门搜索失败:', err);
    }
  },

  open() {
    this.overlay.classList.add('open');
    document.body.style.overflow = 'hidden';
    this.renderHistory();
    setTimeout(() => this.input?.focus(), 300);
  },

  close() {
    this.overlay.classList.remove('open');
    document.body.style.overflow = '';
    // 若本次会话提交过搜索，延迟刷新热搜列表，保证 record 已落盘
    if (window.__searchPendingRecord) {
      window.__searchPendingRecord = false;
      setTimeout(() => this.refreshHotSearch(), 200);
    }
  },

  getHistory() {
    try {
      return JSON.parse(localStorage.getItem(this.KEY)) || [];
    } catch {
      return [];
    }
  },

  saveHistory(terms) {
    localStorage.setItem(this.KEY, JSON.stringify(terms.slice(0, this.MAX_HISTORY)));
  },

  addHistory(term) {
    term = term.trim();
    if (!term) return;
    const history = this.getHistory().filter(t => t.toLowerCase() !== term.toLowerCase());
    history.unshift(term);
    this.saveHistory(history);
    this.renderHistory();
  },

  removeHistory(term) {
    const history = this.getHistory().filter(t => t !== term);
    this.saveHistory(history);
    this.renderHistory();
  },

  renderHistory() {
    if (!this.historyContainer) return;
    const history = this.getHistory();
    this.historyContainer.innerHTML = '';
    if (history.length === 0) {
      this.historyContainer.appendChild(Utils.create('span', { className: 'chip' }, '暂无搜索记录'));
      return;
    }
    const frag = document.createDocumentFragment();
    history.forEach(term => {
      const chip = Utils.create('div', { className: 'chip', dataset: { term } });
      const span = Utils.create('span', {}, term);
      const delBtn = Utils.create('button', {
        className: 'history-delete',
        'aria-label': '删除该搜索记录'
      });
      delBtn.innerHTML = '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M11.9997 10.5865L16.9495 5.63672L18.3637 7.05093L13.4139 12.0007L18.3637 16.9504L16.9495 18.3646L11.9997 13.4149L7.04996 18.3646L5.63574 16.9504L10.5855 12.0007L5.63574 7.05093L7.04996 5.63672L11.9997 10.5865Z"></path></svg>';
      chip.appendChild(span);
      chip.appendChild(delBtn);
      frag.appendChild(chip);
    });
    this.historyContainer.appendChild(frag);
  }
};

// ============================================================
// 10. 手风琴管理器（导航折叠）
// ============================================================
const AccordionManager = {
  init() {
    Utils.on(document, 'click', (e) => {
      const item = e.target.closest('[data-has-submenu]');
      if (!item) return;
      e.stopPropagation();
      this.toggle(item);
    });
    Utils.on(document, 'keydown', (e) => {
      if (e.key !== 'Enter' && e.key !== ' ') return;
      const item = e.target.closest('[data-has-submenu]');
      if (!item || item.tagName === 'BUTTON') return;
      e.preventDefault();
      this.toggle(item);
    });
    Utils.on(document, 'click', (e) => {
      if (!e.target.closest('[data-has-submenu]') && !e.target.closest('.nav-submenu')) {
        Utils.$$('[data-has-submenu]').forEach(item => this.close(item));
      }
    });
  },

  toggle(item) {
    const isOpen = item.classList.contains('open');
    Utils.$$('[data-has-submenu]').forEach(el => this.close(el));
    if (!isOpen) this.open(item);
  },

  open(item) {
    item.classList.add('open');
    item.setAttribute('aria-expanded', 'true');
  },

  close(item) {
    item.classList.remove('open');
    item.setAttribute('aria-expanded', 'false');
  }
};

// ============================================================
// 11. 轮播管理器
// ============================================================
const CarouselManager = {
  slides: [],
  dots: [],
  current: 0,
  total: 0,
  timer: null,
  INTERVAL: 5000,
  SWIPE_THRESHOLD: 50,
  _visibilityHandler: null,

  init() {
    this._stopAutoPlay();
    if (this._visibilityHandler) {
      Utils.off(document, 'visibilitychange', this._visibilityHandler);
      this._visibilityHandler = null;
    }
    this.slides = Utils.$$('.carousel-slide');
    this.dots = Utils.$$('.carousel-dot');
    this.total = this.slides.length;
    this.current = 0;
    if (this.total === 0) return;
    this._bindEvents();
    this._startAutoPlay();
    this._visibilityHandler = () => {
      document.hidden ? this._stopAutoPlay() : this._startAutoPlay();
    };
    Utils.on(document, 'visibilitychange', this._visibilityHandler);
  },

  _bindEvents() {
    const nextBtn = Utils.$('.carousel-arrow.next');
    const prevBtn = Utils.$('.carousel-arrow.prev');
    if (nextBtn) {
      Utils.on(nextBtn, 'click', () => {
        this._restart();
        this.next();
      }, { passive: true });
    }
    if (prevBtn) {
      Utils.on(prevBtn, 'click', () => {
        this._restart();
        this.prev();
      }, { passive: true });
    }
    this.dots.forEach((dot, idx) => {
      Utils.on(dot, 'click', () => {
        this._restart();
        this.show(idx);
      }, { passive: true });
    });
    const viewport = Utils.$('.carousel-viewport');
    if (viewport) {
      let startX = 0;
      Utils.on(viewport, 'touchstart', (e) => {
        startX = e.changedTouches[0].screenX;
      }, { passive: true });
      Utils.on(viewport, 'touchend', (e) => {
        const endX = e.changedTouches[0].screenX;
        if (endX < startX - this.SWIPE_THRESHOLD) {
          this._restart();
          this.next();
        } else if (endX > startX + this.SWIPE_THRESHOLD) {
          this._restart();
          this.prev();
        }
      }, { passive: true });
    }
  },

  show(i) {
    if (!this.slides.length || i < 0 || i >= this.total || i === this.current) return;
    this.slides[this.current]?.classList.remove('active');
    this.dots[this.current]?.classList.remove('active');
    this.dots[this.current]?.setAttribute('aria-selected', 'false');
    this.slides[i]?.classList.add('active');
    this.dots[i]?.classList.add('active');
    this.dots[i]?.setAttribute('aria-selected', 'true');
    this.current = i;
  },

  next() {
    this.show((this.current + 1) % this.total);
  },

  prev() {
    this.show((this.current - 1 + this.total) % this.total);
  },

  _startAutoPlay() {
    if (this.timer || this.total === 0) return;
    this.timer = setInterval(() => this.next(), this.INTERVAL);
  },

  _stopAutoPlay() {
    clearInterval(this.timer);
    this.timer = null;
  },

  _restart() {
    this._stopAutoPlay();
    this._startAutoPlay();
  }
};

// ============================================================
// 14. 目录管理器（TOC）
// ============================================================
const TOCManager = {
  NAV_OFFSET: 80,
  tocLinks: [],
  headings: [],
  ticking: false,
  scrollBound: false,

  init() {
    this.tocLinks = Utils.$$('nav.toc-nav .toc-link');
    if (this.tocLinks.length === 0) return;
    this.headings = [];
    this.tocLinks.forEach(link => {
      const href = link.getAttribute('href');
      if (!href || !href.startsWith('#')) return;
      const target = document.getElementById(href.slice(1));
      if (target) this.headings.push({ link, target });
    });
    if (this.headings.length === 0) return;
    this._bindClick();
    if (!this.scrollBound) {
      this._bindScroll();
      this.scrollBound = true;
    }
    this._updateActive();
  },

  _bindClick() {
    this.tocLinks.forEach(link => {
      Utils.on(link, 'click', (e) => {
        e.preventDefault();
        const href = link.getAttribute('href');
        const target = document.getElementById(href.slice(1));
        if (!target) return;
        this._setActive(link);
        const offset = target.getBoundingClientRect().top + window.scrollY - this.NAV_OFFSET;
        window.scrollTo({
          top: offset,
          behavior: Utils.prefersReducedMotion() ? 'auto' : 'smooth'
        });
      });
    });
  },

  _bindScroll() {
    Utils.on(window, 'scroll', () => {
      if (this.ticking) return;
      this.ticking = true;
      requestAnimationFrame(() => {
        this._updateActive();
        this.ticking = false;
      });
    });
  },

  _updateActive() {
    const scrollY = window.scrollY + this.NAV_OFFSET + 1;
    let activeIndex = -1;
    if (this.headings.length > 0) {
      const firstTop = this.headings[0].target.offsetTop;
      if (firstTop > scrollY) {
        this._clearActive();
        return;
      }
    }
    for (let i = 0; i < this.headings.length; i++) {
      const top = this.headings[i].target.offsetTop;
      if (top > scrollY) {
        activeIndex = i - 1;
        break;
      }
    }
    if (activeIndex === -1 && this.headings.length > 0) {
      const last = this.headings[this.headings.length - 1];
      if (last.target.offsetTop + last.target.offsetHeight > scrollY - this.NAV_OFFSET) {
        activeIndex = this.headings.length - 1;
      }
    }
    if (activeIndex >= 0) {
      this._setActive(this.headings[activeIndex].link);
    } else {
      this._clearActive();
    }
  },

  _setActive(activeLink) {
    this.tocLinks.forEach(link => {
      link.classList.toggle('active', link === activeLink);
    });
  },

  _clearActive() {
    this.tocLinks.forEach(link => link.classList.remove('active'));
  }
};

// ============================================================
// 14.5 文章内目录（[toc]）管理器
// ============================================================
const PostTocManager = {
  NAV_OFFSET: 80,
  _bound: false,

  init() {
    if (this._bound) return;
    this._bound = true;
    Utils.on(document, 'click', (e) => {
      const link = e.target.closest('.post-toc-link');
      if (!link) return;
      const href = link.getAttribute('href');
      if (!href || !href.startsWith('#')) return;
      const target = document.getElementById(href.slice(1));
      if (!target) return;
      e.preventDefault();
      const offset = target.getBoundingClientRect().top + window.scrollY - this.NAV_OFFSET;
      window.scrollTo({
        top: offset,
        behavior: Utils.prefersReducedMotion() ? 'auto' : 'smooth'
      });
    });
  }
};

// ============================================================
// 15. 选项卡管理器
// ============================================================
const TabsManager = {
  init() {
    const groups = Utils.$$('[data-tabs]');
    if (groups.length === 0) return;
    groups.forEach(group => {
      const tabs = Utils.$$(':scope > .tabs-nav > .tab', group);
      const panels = Utils.$$(':scope > .tabs-panel', group);
      if (tabs.length === 0 || panels.length === 0) return;
      this._applyDefault(group, tabs, panels);
      tabs.forEach((tab) => {
        Utils.on(tab, 'click', () => this._activate(group, tab, panels));
        Utils.on(tab, 'keydown', (e) => this._onKeydown(e, group, tab, tabs, panels));
      });
    });
  },

  _applyDefault(group, tabs, panels) {
    const raw = group.dataset.default;
    if (raw === undefined || raw === '') return;
    const idx = parseInt(raw, 10);
    if (!Number.isFinite(idx) || idx < 1 || idx > tabs.length) {
      console.warn('[TabsManager] data-default 越界或非法:', raw, '（应为 1~' + tabs.length + '）');
      return;
    }
    this._activate(group, tabs[idx - 1], panels);
  },

  _activate(group, activeTab, panels) {
    const target = activeTab.dataset.tab;
    Utils.$$(':scope > .tabs-nav > .tab', group).forEach(t => {
      const isActive = t === activeTab;
      t.classList.toggle('is-active', isActive);
      t.setAttribute('aria-selected', isActive ? 'true' : 'false');
      t.setAttribute('tabindex', isActive ? '0' : '-1');
    });
    panels.forEach(p => {
      p.classList.toggle('is-active', p.dataset.panel === target);
    });
  },

  _onKeydown(e, group, tab, tabs, panels) {
    const total = tabs.length;
    const idx = tabs.indexOf(tab);
    let next = null;
    switch (e.key) {
      case 'ArrowRight':
      case 'ArrowDown':
        next = tabs[(idx + 1) % total];
        break;
      case 'ArrowLeft':
      case 'ArrowUp':
        next = tabs[(idx - 1 + total) % total];
        break;
      case 'Home':
        next = tabs[0];
        break;
      case 'End':
        next = tabs[total - 1];
        break;
      default:
        return;
    }
    e.preventDefault();
    next.focus();
    this._activate(group, next, panels);
  }
};

// ============================================================
// 16. 折叠框管理器
// ============================================================
const CollapseManager = {
  _bound: false,

  init() {
    if (this._bound) { return; }
    this._bound = true;

    Utils.on(document, 'click', (e) => {
      const header = e.target.closest('.collapse-header');
      if (!header) return;
      const collapse = header.closest('.collapse');
      if (!collapse) return;
      this._toggle(collapse);
    });
    Utils.on(document, 'keydown', (e) => {
      if (e.key !== 'Enter' && e.key !== ' ') return;
      const header = e.target.closest('.collapse-header');
      if (!header) return;
      const collapse = header.closest('.collapse');
      if (!collapse) return;
      e.preventDefault();
      this._toggle(collapse);
    });
  },

  _toggle(collapse) {
    const willOpen = !collapse.classList.contains('is-open');
    collapse.classList.toggle('is-open', willOpen);
    collapse.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
  }
};

// ============================================================
// 17. 点赞管理器
// ============================================================
const LikeManager = {
  KEY: 'xpro_liked_cids',
  _bound: false,

  init() {
    this._syncButtonsFromStorage();

    if (!this._bound) {
      this._bound = true;
      Utils.on(document, 'click', (e) => {
        const btn = e.target.closest('.card-action.like, .post-action-btn.like');
        if (!btn) return;
        e.preventDefault();
        this.toggle(btn);
      });
    }
  },

  _getLikedCids() {
    try {
      const raw = localStorage.getItem(this.KEY);
      const parsed = raw ? JSON.parse(raw) : [];
      return Array.isArray(parsed) ? parsed : [];
    } catch (e) {
      return [];
    }
  },

  _addLikedCid(cid) {
    const cids = this._getLikedCids();
    const id = String(cid);
    if (!cids.includes(id)) {
      cids.push(id);
      localStorage.setItem(this.KEY, JSON.stringify(cids));
    }
  },

  _syncButtonsFromStorage() {
    const likedCids = new Set(this._getLikedCids());

    Utils.$$('.card-action.like, .post-action-btn.like').forEach(btn => {
      const cid = btn.dataset.cid;
      if (!cid) return;

      if (btn.classList.contains('liked')) {
        likedCids.add(cid);
        this._setHeartFilled(btn, true);
      } else if (likedCids.has(cid)) {
        btn.classList.add('liked');
        this._setHeartFilled(btn, true);
      }
    });

    localStorage.setItem(this.KEY, JSON.stringify(Array.from(likedCids)));
  },

  async toggle(btn) {
    const countEl = btn.querySelector('.count');
    if (!countEl) return;

    const cid = btn.dataset.cid;
    if (!cid || btn.disabled) return;

    if (btn.classList.contains('liked')) {
      if (typeof SnackbarManager !== 'undefined') {
        SnackbarManager.show('您已点赞', 'info');
      }
      return;
    }

    btn.disabled = true;
    btn.style.transform = 'scale(1.2)';

    try {
      const res = await fetch(window.XPRO_LIKE_URL || '/?action=like', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `cid=${encodeURIComponent(cid)}`,
        credentials: 'same-origin'
      });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      const json = await res.json();
      if (!json.success) throw new Error(json.error || 'API error');

      btn.classList.add('liked');
      countEl.textContent = Utils.formatCount(json.likes);
      this._setHeartFilled(btn, true);
      this._addLikedCid(cid);
      this._updateOtherButtons(cid, json.likes);
      this._clearSwupCache();

      if (typeof SnackbarManager !== 'undefined') {
        SnackbarManager.show('感谢认可，已点赞', 'success');
      }
    } catch (err) {
      console.warn('[LikeManager] toggle failed:', err.message);
    } finally {
      setTimeout(() => {
        btn.style.transform = '';
        btn.disabled = false;
      }, 200);
    }
  },

  _updateOtherButtons(cid, likes) {
    const id = String(cid);
    Utils.$$(`.card-action.like[data-cid="${id}"], .post-action-btn.like[data-cid="${id}"]`).forEach(btn => {
      if (btn.classList.contains('liked')) return;
      btn.classList.add('liked');
      const countEl = btn.querySelector('.count');
      if (countEl) countEl.textContent = Utils.formatCount(likes);
      this._setHeartFilled(btn, true);
    });
  },

  _clearSwupCache() {
    if (window.xproSwup?.cache?.clear) {
      window.xproSwup.cache.clear();
    }
  },

  _setHeartFilled(btn, filled) {
    const path = btn.querySelector('.icon path');
    if (!path) return;
    const outline = 'M16.5 3C19.5376 3 22 5.5 22 9C22 16 14.5 20 12 21.5C9.5 20 2 16 2 9C2 5.5 4.5 3 7.5 3C9.35997 3 11 4 12 5C13 4 14.64 3 16.5 3ZM12.9339 18.6038C13.8155 18.0485 14.61 17.4955 15.3549 16.9029C18.3337 14.533 20 11.9435 20 9C20 6.64076 18.463 5 16.5 5C15.4241 5 14.2593 5.56911 13.4142 6.41421L12 7.82843L10.5858 6.41421C9.74068 5.56911 8.5759 5 7.5 5C5.55906 5 4 6.6565 4 9C4 11.9435 5.66627 14.533 8.64514 16.9029C9.39 17.4955 10.1845 18.0485 11.0661 18.6038C11.3646 18.7919 11.6611 18.9729 12 19.1752C12.3389 18.9729 12.6354 18.7919 12.9339 18.6038Z';
    const filledPath = 'M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z';
    path.setAttribute('d', filled ? filledPath : outline);
  }
};

// ============================================================
// 18. 评论管理器（回复模式）
// ============================================================
var PRIVATE_COMMENT_ICON_PATH = 'M19 10H20C20.5523 10 21 10.4477 21 11V21C21 21.5523 20.5523 22 20 22H4C3.44772 22 3 21.5523 3 21V11C3 10.4477 3.44772 10 4 10H5V9C5 5.13401 8.13401 2 12 2C15.866 2 19 5.13401 19 9V10ZM17 10V9C17 6.23858 14.7614 4 12 4C9.23858 4 7 6.23858 7 9V10H17ZM11 14V18H13V14H11Z';
var PRIVATE_COMMENT_BADGE_HTML = '<span class="comment-item-badge private"><svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="' + PRIVATE_COMMENT_ICON_PATH + '"></path></svg>私密</span>';
var PRIVATE_COMMENT_LOCKED_TEXT = '该评论为私密评论，仅文章作者与评论发起者可见';
var PRIVATE_COMMENT_LOCKED_HTML = '<div class="comment-private-lock" role="note"><span class="comment-private-lock-icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24"><path d="' + PRIVATE_COMMENT_ICON_PATH + '"></path></svg></span><span class="comment-private-lock-text">' + PRIVATE_COMMENT_LOCKED_TEXT + '</span></div>';

const CommentManager = {
  form: null,
  textarea: null,
  cancelBtn: null,
  privateCheckbox: null,
  currentReplyTo: null,
  listenersBound: false,

  init() {
    this.form = Utils.$('#comment-form');
    this.textarea = Utils.$('#comment-form-textarea');
    this.cancelBtn = Utils.$('#comment-form-cancel');
    this.privateCheckbox = Utils.$('#comment-form-private');
    if (!this.form) return;
    if (this.cancelBtn) this.cancelBtn.hidden = true;
    if (!this.listenersBound) {
      this._bindReplyButtons();
      this._bindMentionClicks();
      this._bindEscapeKey();
      this._bindLoadMore();
      this.listenersBound = true;
    }
    this._bindCancelButton();
    this._bindPrivateToggle();
    this._bindFormSubmit();
  },

  _bindReplyButtons() {
    Utils.on(document, 'click', (e) => {
      if (!e.target || !e.target.closest) return;
      const btn = e.target.closest('.comment-item-action[aria-label*="回复"]');
      if (!btn) return;
      const commentItem = btn.closest('.comment-item');
      if (!commentItem) return;
      e.preventDefault();
      const author = (commentItem.querySelector('.comment-item-author') || {}).textContent;
      if (!author || !author.trim()) return;
      if (this.currentReplyTo === commentItem.id) {
        this.clearReply();
        return;
      }
      this.setReply(commentItem.id, author.trim());
    });
  },

  _bindMentionClicks() {
    Utils.on(document, 'click', (e) => {
      if (!e.target || !e.target.closest) return;
      const mention = e.target.closest('.comment-reply-mention');
      if (!mention) return;
      e.preventDefault();
      const targetId = (mention.getAttribute('href') || '').slice(1);
      if (!targetId) return;
      const target = Utils.$('#' + (window.CSS && CSS.escape ? CSS.escape(targetId) : targetId));
      if (!target) return;
      target.classList.remove('highlight');
      target.style.animation = 'none';
      var top = target.getBoundingClientRect().top + window.pageYOffset - 80;
      window.scrollTo({ top: top, behavior: Utils.prefersReducedMotion() ? 'auto' : 'smooth' });
      setTimeout(function () {
        target.classList.add('highlight');
        target.style.animation = 'commentHighlight 2s ease';
        setTimeout(function () {
          target.classList.remove('highlight');
          // 保持内联 none，避免 animation-name 回退触发 fadeInUp 重播
          target.style.animation = 'none';
        }, 2100);
      }, 50);
    });
  },

  _bindCancelButton() {
    if (!this.cancelBtn) return;
    var oldHandler = this.cancelBtn._cancelHandler;
    if (oldHandler) {
      Utils.off(this.cancelBtn, 'click', oldHandler);
    }
    var handler = function () { this.clearReply(); }.bind(this);
    this.cancelBtn._cancelHandler = handler;
    Utils.on(this.cancelBtn, 'click', handler);
  },

  _bindEscapeKey() {
    Utils.on(document, 'keydown', (e) => {
      if (e.key === 'Escape' && this.currentReplyTo) {
        this.clearReply();
      }
    });
  },

  _bindPrivateToggle() {
    if (!this.privateCheckbox || !this.textarea) return;
    var oldHandler = this.privateCheckbox._toggleHandler;
    if (oldHandler) {
      Utils.off(this.privateCheckbox, 'change', oldHandler);
    }
    var handler = function () {
      this.textarea.classList.toggle('is-private', this.privateCheckbox.checked);
      if (this.privateCheckbox.checked) {
        this.textarea.placeholder = '已开启私密评论/回复...';
      } else if (this.currentReplyTo) {
        this.textarea.placeholder = '回复 ' + (this.replyAuthorName || '');
      } else {
        this.textarea.placeholder = '写下你的想法...';
      }
    }.bind(this);
    this.privateCheckbox._toggleHandler = handler;
    Utils.on(this.privateCheckbox, 'change', handler);
  },

_bindFormSubmit() {
    if (!this.form) return;
    var self = this;
    
    // 移除旧的 submit 监听器（防止重复绑定）
    var oldHandler = this.form._submitHandler;
    if (oldHandler) {
        Utils.off(this.form, 'submit', oldHandler);
    }
    
    var submitHandler = function (e) {
        e.preventDefault();
        
        // 评论内容不能为空
        var textValue = self.textarea ? self.textarea.value.trim() : '';
        if (!textValue) {
            SnackbarManager.show('评论内容不能为空', 'danger', 3000);
            if (self.textarea) self.textarea.focus();
            return;
        }
        
        // 防重锁
        if (self.form.dataset.submitting === 'true') {
            console.log('[CommentManager] 阻止重复提交');
            return;
        }
        self.form.dataset.submitting = 'true';
        
        var btn = self.form.querySelector('.comment-form-btn.primary');
        if (btn) {
            btn.disabled = true;
            btn.textContent = '发送中...';
        }
        
        var formData = new FormData(self.form);
        formData.append('themeAction', 'comment');
        formData.append('cid', self.form.dataset.cid || window.XPRO_COMMENT_CID || '0');
        if (self.currentReplyTo) {
            var id = self.currentReplyTo.replace('comment-', '');
            formData.append('parent', id);
        }
        if (self.privateCheckbox && self.privateCheckbox.checked) {
            formData.append('isPrivate', '1');
        }
        
        var searchParams = new URLSearchParams();
        formData.forEach(function (v, k) { searchParams.append(k, v); });
        // 使用评论表单提供的绝对提交地址（带 index.php），避免 PJAX 伪静态 URL 下相对路径 404
        var url = (self.form.dataset.commentUrl || window.location.pathname) + '?themeAction=comment';
        
        fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: searchParams.toString(),
            credentials: 'same-origin'
        })
        .then(function (res) { 
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json(); 
        })
        .then(function (data) {
            // 恢复按钮
            if (btn) {
                btn.disabled = false;
                btn.textContent = '发送';
            }
            self.form.dataset.submitting = 'false';
            
            if (data.status === 1) {
                if (data.comment && data.comment.status !== 'waiting') {
                    self._insertComment(data.comment);
                }
                self.clearReply();
                self.textarea.value = '';
                self.textarea.placeholder = '写下你的想法...';
                self.textarea.classList.remove('is-private');
                if (self.privateCheckbox) self.privateCheckbox.checked = false;
                // 回复可见：评论通过后服务端返回解锁后的正文，直接替换并重新初始化内容区模块
                if (data.replyUnlocked && typeof data.postContent === 'string' && data.postContent !== '') {
                    var postContent = Utils.$('.post-content');
                    if (postContent) {
                        postContent.innerHTML = data.postContent;
                        AppModules.runGroup(AppModules.content);
                    }
                    if (window.xproSwup && window.xproSwup.cache && window.xproSwup.cache.clear) {
                        window.xproSwup.cache.clear();
                    }
                }
                if (data.replyUnlocked) {
                    SnackbarManager.show('评论成功，回复可见内容已解锁', 'success', 3000);
                } else if (data.msg) {
                    SnackbarManager.show(data.msg, data.comment && data.comment.status === 'waiting' ? 'warning' : 'success', 3000);
                }
            } else {
                SnackbarManager.show(data.msg || '提交失败', 'danger', 4000);
            }
        })
        .catch(function (err) {
            console.error('[CommentManager] 提交异常:', err);
            if (btn) {
                btn.disabled = false;
                btn.textContent = '发送';
            }
            self.form.dataset.submitting = 'false';
            SnackbarManager.show('网络错误，请稍后重试', 'danger', 4000);
        });
    };
    
    this.form._submitHandler = submitHandler;
    Utils.on(this.form, 'submit', submitHandler);
},

_insertComment(comment) {
    if (!comment || !comment.coid) return;
    var list = Utils.$('.comment-list');
    if (!list) return;
    
    var html = '';
    html += '<article class="comment-item';
    if (comment.parent > 0) html += ' is-reply';
    if (comment.isPrivate) html += comment.locked ? ' is-private is-private-locked' : ' is-private';
    html += '" id="comment-' + comment.coid + '">';
    html += '<img src="' + (comment.avatar || '') + '" alt="' + comment.author + '的头像" class="avatar" loading="lazy">';
    html += '<div class="comment-item-body">';
    html += '<div class="comment-item-meta">';
    if (comment.url) {
        html += '<a href="' + comment.url + '" class="comment-item-author" rel="external nofollow" target="_blank">' + comment.author + '</a>';
    } else {
        html += '<span class="comment-item-author">' + comment.author + '</span>';
    }
    if (comment.isAuthor) html += '<span class="comment-item-badge">作者</span>';
    if (comment.isPrivate) html += PRIVATE_COMMENT_BADGE_HTML;
    html += '<time class="comment-item-date" datetime="' + comment.datetime + '">' + comment.datetime + '</time>';
    html += '</div>';
    if (comment.parent > 0 && comment.parentAuthor) {
        html += '<blockquote class="comment-quote' + (comment.parentLocked ? ' is-locked' : '') + '">';
        html += '<a href="#comment-' + comment.parent + '" class="comment-reply-mention">@' + comment.parentAuthor + '</a>';
        if (comment.parentLocked) {
            html += '<p class="comment-quote-text">' + PRIVATE_COMMENT_LOCKED_TEXT + '</p>';
        } else if (comment.parentText) {
            html += '<p class="comment-quote-text">' + comment.parentText + '</p>';
        }
        html += '</blockquote>';
    }
    if (comment.locked) {
        html += '<div class="comment-item-text is-locked">' + PRIVATE_COMMENT_LOCKED_HTML + '</div>';
    } else {
        html += '<div class="comment-item-text">' + (comment.content || '') + '</div>';
    }
    html += '<div class="comment-item-actions">';
    html += '<button class="comment-item-action" aria-label="回复这条评论">';
    html += '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M10 3H14C18.4183 3 22 6.58172 22 11C22 15.4183 18.4183 19 14 19V22.5C9 20.5 2 17.5 2 11C2 6.58172 5.58172 3 10 3ZM12 17H14C17.3137 17 20 14.3137 20 11C20 7.68629 17.3137 5 14 5H10C6.68629 5 4 7.68629 4 11C4 14.61 6.46208 16.9656 12 19.4798V17Z"></path></svg>';
    html += '回复';
    html += '</button>';
    html += '</div>';
    html += '</div>';
    html += '</article>';
    
    var wrapper = Utils.create('div', { className: '' });
    wrapper.innerHTML = html;
    var el = wrapper.firstElementChild;
    el.style.animation = 'none';
    
    if (comment.parent > 0 && this.currentReplyTo) {
        // 回复：插入到父评论后面
        var parentEl = Utils.$('#' + this.currentReplyTo);
        if (parentEl) {
            parentEl.insertAdjacentElement('afterend', el);
        } else {
            list.appendChild(el);
        }
    } else {
        // 顶级评论：插入到列表最前面
        if (list.firstElementChild) {
            list.insertBefore(el, list.firstElementChild);
        } else {
            list.appendChild(el);
        }
    }
    
    // 更新评论计数
    var countEl = Utils.$('.post-comments-title');
    if (countEl) {
        var match = countEl.textContent.match(/\d+/);
        if (match) {
            countEl.textContent = '评论（' + (parseInt(match[0], 10) + 1) + '）';
        }
    }
  },

  _bindLoadMore() {
    var self = this;
    Utils.on(document, 'click', function (e) {
      var btn = e.target.closest('.post-comments .author-comments-more');
      if (!btn) return;
      e.preventDefault();
      self._loadMoreComments(btn);
    });
  },

  _loadMoreComments(btn) {
    if (btn.disabled || btn.classList.contains('is-loading')) return;
    var self = this;
    var cid = parseInt(btn.dataset.cid, 10) || 0;
    var page = parseInt(btn.dataset.nextPage, 10) || 2;
    var pageSize = parseInt(btn.dataset.pageSize, 10) || 10;
    var order = btn.dataset.order || 'ASC';
    if (!cid) return;

    btn.disabled = true;
    btn.classList.add('is-loading');

    var url = '?themeAction=loadMoreComments&cid=' + cid + '&page=' + page + '&pageSize=' + pageSize + '&order=' + order;

    fetch(url, { method: 'GET', credentials: 'same-origin' })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        btn.disabled = false;
        btn.classList.remove('is-loading');
        if (data.status !== 1 || !data.comments || data.comments.length === 0) {
          btn.style.display = 'none';
          return;
        }
        var list = Utils.$('.comment-list');
        if (!list) return;
        var frag = document.createDocumentFragment();
        data.comments.forEach(function (top) {
          self._appendCommentHtml(top, frag);
          if (top.descendants && top.descendants.length) {
            top.descendants.forEach(function (desc) {
              self._appendCommentHtml(desc, frag);
            });
          }
        });
        list.appendChild(frag);
        if (data.hasMore) {
          btn.dataset.nextPage = String(page + 1);
        } else {
          btn.style.display = 'none';
        }
      })
      .catch(function () {
        btn.disabled = false;
        btn.classList.remove('is-loading');
        SnackbarManager.show('加载失败，请稍后重试', 'danger');
      });
  },

  _appendCommentHtml(comment, container) {
    if (!comment || !comment.coid) return;
    var html = '';
    html += '<article class="comment-item';
    if (comment.parent > 0) html += ' is-reply';
    if (comment.isPrivate) html += comment.locked ? ' is-private is-private-locked' : ' is-private';
    html += '" id="comment-' + comment.coid + '" style="animation:none;">';
    html += '<img src="' + (comment.avatar || '') + '" alt="' + comment.author + '的头像" class="avatar" loading="lazy">';
    html += '<div class="comment-item-body">';
    html += '<div class="comment-item-meta">';
    if (comment.url) {
      html += '<a href="' + comment.url + '" class="comment-item-author" rel="external nofollow" target="_blank">' + comment.author + '</a>';
    } else {
      html += '<span class="comment-item-author">' + comment.author + '</span>';
    }
    if (comment.isAuthor) html += '<span class="comment-item-badge">作者</span>';
    if (comment.isPrivate) html += PRIVATE_COMMENT_BADGE_HTML;
    html += '<time class="comment-item-date" datetime="' + comment.datetime + '">' + comment.datetime + '</time>';
    html += '</div>';
    if (comment.parent > 0 && comment.parentAuthor) {
      html += '<blockquote class="comment-quote' + (comment.parentLocked ? ' is-locked' : '') + '">';
      html += '<a href="#comment-' + comment.parent + '" class="comment-reply-mention">@' + comment.parentAuthor + '</a>';
      if (comment.parentLocked) {
        html += '<p class="comment-quote-text">' + PRIVATE_COMMENT_LOCKED_TEXT + '</p>';
      } else if (comment.parentText) {
        html += '<p class="comment-quote-text">' + comment.parentText + '</p>';
      }
      html += '</blockquote>';
    }
    if (comment.locked) {
      html += '<div class="comment-item-text is-locked">' + PRIVATE_COMMENT_LOCKED_HTML + '</div>';
    } else {
      html += '<div class="comment-item-text">' + (comment.content || '') + '</div>';
    }
    html += '<div class="comment-item-actions">';
    html += '<button class="comment-item-action" aria-label="回复这条评论">';
    html += '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M10 3H14C18.4183 3 22 6.58172 22 11C22 15.4183 18.4183 19 14 19V22.5C9 20.5 2 17.5 2 11C2 6.58172 5.58172 3 10 3ZM12 17H14C17.3137 17 20 14.3137 20 11C20 7.68629 17.3137 5 14 5H10C6.68629 5 4 7.68629 4 11C4 14.61 6.46208 16.9656 12 19.4798V17Z"></path></svg>';
    html += '回复';
    html += '</button>';
    html += '</div>';
    html += '</div>';
    html += '</article>';
    var div = document.createElement('div');
    div.innerHTML = html;
    container.appendChild(div.firstElementChild);
  },

  setReply(commentId, authorName) {
    const targetComment = Utils.$('#' + commentId);
    if (!targetComment) return;
    targetComment.insertAdjacentElement('afterend', this.form);
    if (this.textarea) {
      this.textarea.placeholder = (this.privateCheckbox && this.privateCheckbox.checked)
        ? '已开启私密评论/回复...'
        : '回复 ' + authorName;
      this.textarea.value = '';
      this.textarea.focus();
    }
    if (this.cancelBtn) this.cancelBtn.hidden = false;
    const top = this.form.getBoundingClientRect().top + window.scrollY - 80;
    window.scrollTo({
      top,
      behavior: Utils.prefersReducedMotion() ? 'auto' : 'smooth'
    });
    this.currentReplyTo = commentId;
    this.replyAuthorName = authorName;
  },

  clearReply() {
    this.currentReplyTo = null;
    this.replyAuthorName = null;
    if (this.textarea) {
      this.textarea.value = '';
      this.textarea.placeholder = (this.privateCheckbox && this.privateCheckbox.checked)
        ? '已开启私密评论/回复...'
        : '写下你的想法...';
    }
    if (this.cancelBtn) this.cancelBtn.hidden = true;
    const commentList = Utils.$('.comment-list');
    if (commentList && this.form) {
      commentList.insertBefore(this.form, commentList.firstChild);
    }
  }
};

// ============================================================
// 18.5 评论表情选择器（Emoji / 颜文字 / owo）
// ============================================================
var COMMENT_EMOJI_CATEGORIES = [
  {
    key: 'common',
    label: '常用',
    items: ['😀', '😂', '😊', '😍', '🥰', '😘', '😎', '🤔', '😅', '😭', '😡', '👍', '👏', '🙏', '🎉', '❤️', '🔥', '✨', '💯', '💪', '🥺', '😴', '🤗', '👀']
  },
  {
    key: 'smile',
    label: '笑脸',
    items: ['😀', '😃', '😄', '😁', '😆', '😅', '😂', '🤣', '🥲', '😊', '😇', '🙂', '🙃', '😉', '😌', '😍', '🥰', '😘', '😋', '😛', '😝', '😜', '🤪', '🤨', '🧐', '🤓', '😎', '🤩', '🥳', '😏', '😒', '😔', '😟', '😕', '🙁', '😣', '😖', '😫', '😩', '🥺', '😢', '😭', '😤', '😠', '😡', '🤯', '😳', '🥵', '🥶', '😱', '😨', '😰', '😥', '😓', '🤗', '🤔', '🤭', '🤫', '😶', '😐', '😑', '😬', '🙄', '😯', '😮', '😲', '🥱', '😴', '🤤', '😪', '😵', '🤢', '🤮', '🤧', '😷', '🤒', '🤕']
  },
  {
    key: 'gesture',
    label: '手势',
    items: ['👍', '👎', '👌', '✌️', '🤞', '🤟', '🤘', '🤙', '👈', '👉', '👆', '👇', '☝️', '👋', '🤚', '🖐️', '🖖', '👏', '🙌', '👐', '🤲', '🤝', '🙏', '💪', '✍️', '💅', '🤳', '👀', '👁️', '👄', '👅', '👂', '👃']
  },
  {
    key: 'heart',
    label: '爱心',
    items: ['❤️', '🧡', '💛', '💚', '💙', '💜', '🖤', '🤍', '🤎', '💔', '❣️', '💕', '💞', '💓', '💗', '💖', '💘', '💝', '💟', '♥️', '💋', '💌']
  },
  {
    key: 'animal',
    label: '动物',
    items: ['🐶', '🐱', '🐭', '🐹', '🐰', '🦊', '🐻', '🐼', '🐨', '🐯', '🦁', '🐮', '🐷', '🐸', '🐵', '🙈', '🙉', '🙊', '🐒', '🐔', '🐧', '🐦', '🐤', '🐣', '🦆', '🦅', '🦉', '🦄', '🐝', '🐛', '🦋', '🐌', '🐞', '🐢', '🐍', '🐙', '🦑', '🦀', '🐬', '🐳', '🐟', '🐠', '🐡', '🌸', '🌺', '🌻', '🌹', '🌷', '🌱', '🌲', '🌳', '🍀', '🍁', '🍂']
  },
  {
    key: 'food',
    label: '美食',
    items: ['🍎', '🍊', '🍋', '🍌', '🍉', '🍇', '🍓', '🍒', '🍑', '🥭', '🍍', '🥥', '🥝', '🍅', '🥑', '🥕', '🌽', '🌶️', '🥒', '🥬', '🥦', '🍄', '🥜', '🍞', '🥐', '🥖', '🥞', '🧀', '🍖', '🍗', '🥩', '🥓', '🍔', '🍟', '🍕', '🌭', '🥪', '🌮', '🌯', '🥗', '🍿', '🍦', '🍰', '🎂', '🍫', '🍬', '🍭', '🍩', '🍪', '☕', '🍵', '🥤', '🍺', '🍻', '🍷', '🥂']
  },
  {
    key: 'activity',
    label: '活动',
    items: ['⚽', '🏀', '🏈', '⚾', '🎾', '🏐', '🏉', '🎱', '🏓', '🏸', '🥊', '🎮', '🕹️', '🎯', '🎲', '🧩', '🎨', '🎬', '🎤', '🎧', '🎵', '🎶', '🎹', '🥁', '🎸', '🎻', '🏆', '🥇', '🥈', '🥉', '🏅', '🎁', '🎈', '🎊', '🎃', '🎄']
  },
  {
    key: 'symbol',
    label: '符号',
    items: ['✅', '❌', '⭕', '❗', '❓', '💯', '🔥', '⭐', '🌟', '✨', '⚡', '💥', '💫', '💦', '💨', '💤', '💢', '💬', '💭', '⏰', '⌛', '⚠️', '♻️', '➕', '➖', '➗', '✖️', '🔝', '🔴', '🟠', '🟡', '🟢', '🔵', '🟣', '⚫', '⚪']
  }
];

var COMMENT_KAOMOJI = [
  '( ゜- ゜)つロ',
  '_(:з」∠)_',
  '（⌒▽⌒）',
  '（￣▽￣）',
  '⌓‿⌓',
  '(=・ω・=)',
  '(*°▽°*)八(*°▽°*)♪',
  '✿ヽ(°▽°)ノ✿',
  '(¦3【▓▓】',
  '눈_눈',
  '(ಡωಡ)',
  '_(≧∇≦」∠)_',
  '━━━∑(ﾟ□ﾟ*川━',
  '(｀・ω・´)',
  '(￣3￣)',
  '✧(≖ ◡ ≖✿)',
  '(･∀･)',
  '(〜￣△￣)〜',
  '→_→',
  '(°∀°)ﾉ',
  '╮(￣▽￣)╭',
  '( ´_ゝ｀)',
  '←_←',
  '(;¬_¬)',
  '(ﾟДﾟ≡ﾟдﾟ)!?',
  '( ´･･)ﾉ(._.`)',
  'Σ(ﾟдﾟ;)',
  'Σ( ￣□￣||)<',
  '(´；ω；`)',
  '（/TДT)/',
  '(^・ω・^)',
  '(｡･ω･｡)',
  '(●￣(ｴ)￣●)',
  'ε=ε=(ノ≧∇≦)ノ',
  '(´･_･`)',
  '(-_-#)',
  '（￣へ￣）',
  '(￣ε(#￣) Σ',
  '(╯°口°)╯(┴—┴',
  'ヽ(`Д´)ﾉ',
  '("▔□▔)/',
  '(º﹃º )',
  '(๑>؂<๑）',
  '｡ﾟ(ﾟ´Д｀)ﾟ｡',
  '(∂ω∂)',
  '(┯_┯)',
  '(・ω< )★',
  '( ๑ˊ•̥▵•)੭₎₎',
  '¥ㄟ(´･ᴗ･`)ノ¥',
  'Σ_(꒪ཀ꒪」∠)_',
  '٩(๛ ˘ ³˘)۶❤',
  '(๑‾᷅^‾᷅๑)'
];

const CommentEmojiManager = {
  form: null,
  panel: null,
  trigger: null,
  textarea: null,
  outsideBound: false,
  escapeBound: false,
  owoCache: {},

  init() {
    this.form = Utils.$('#comment-form');
    this.panel = Utils.$('#comment-emoji-panel');
    this.trigger = Utils.$('#comment-emoji-trigger');
    this.textarea = Utils.$('#comment-form-textarea');
    if (!this.form || !this.panel || !this.trigger) {
      this.form = null;
      this.panel = null;
      this.trigger = null;
      return;
    }
    this._bindTrigger();
    this._bindPanel();
    this._bindOutside();
    this._bindEscape();
  },

  _bindTrigger() {
    var trigger = this.trigger;
    var oldHandler = trigger._emojiTriggerHandler;
    if (oldHandler) {
      Utils.off(trigger, 'click', oldHandler);
    }
    var handler = function (e) {
      e.preventDefault();
      this._togglePanel();
    }.bind(this);
    trigger._emojiTriggerHandler = handler;
    Utils.on(trigger, 'click', handler);
  },

  _bindPanel() {
    var panel = this.panel;
    var oldHandler = panel._emojiClickHandler;
    if (oldHandler) {
      Utils.off(panel, 'click', oldHandler);
    }
    var handler = function (e) {
      var target = e.target;
      if (!target || !target.closest) return;
      var tab = target.closest('.comment-emoji-tab');
      if (tab && panel.contains(tab)) {
        e.preventDefault();
        this._switchTab(tab.getAttribute('data-tab'));
        return;
      }
      var cat = target.closest('.comment-emoji-cat');
      if (cat && panel.contains(cat)) {
        e.preventDefault();
        this._renderEmojiCategory(cat.getAttribute('data-cat'));
        return;
      }
      var emojiBtn = target.closest('.comment-emoji-item');
      if (emojiBtn && panel.contains(emojiBtn)) {
        e.preventDefault();
        this._insert(emojiBtn.getAttribute('data-emoji') || '');
        this._togglePanel(false);
        return;
      }
      var kaomojiBtn = target.closest('.comment-kaomoji-item');
      if (kaomojiBtn && panel.contains(kaomojiBtn)) {
        e.preventDefault();
        this._insert(kaomojiBtn.getAttribute('data-kaomoji') || '');
        this._togglePanel(false);
        return;
      }
      var folderBtn = target.closest('.comment-owo-folder');
      if (folderBtn && panel.contains(folderBtn)) {
        e.preventDefault();
        this._switchOwoFolder(folderBtn.getAttribute('data-folder'));
        return;
      }
      var owoBtn = target.closest('.comment-owo-item');
      if (owoBtn && panel.contains(owoBtn)) {
        e.preventDefault();
        var shortcode = owoBtn.getAttribute('data-owo') || '';
        if (!shortcode) return;
        this._insert(shortcode);
        this._togglePanel(false);
        return;
      }
    }.bind(this);
    panel._emojiClickHandler = handler;
    Utils.on(panel, 'click', handler);
  },

  _bindOutside() {
    if (this.outsideBound) return;
    this.outsideBound = true;
    Utils.on(document, 'click', function (e) {
      if (!this.panel || this.panel.hidden) return;
      if (e.target && e.target.closest && e.target.closest('.comment-emoji-picker')) return;
      this._togglePanel(false);
    }.bind(this));
  },

  _bindEscape() {
    if (this.escapeBound) return;
    this.escapeBound = true;
    Utils.on(document, 'keydown', function (e) {
      if (e.key !== 'Escape' || !this.panel || this.panel.hidden) return;
      this._togglePanel(false);
      if (this.trigger) {
        this.trigger.focus();
      }
    }.bind(this));
  },

  _togglePanel(open) {
    if (!this.panel || !this.trigger) return;
    var willOpen = typeof open === 'boolean' ? open : this.panel.hidden;
    if (willOpen) {
      this.panel.hidden = false;
      this.trigger.setAttribute('aria-expanded', 'true');
      var activeTab = this.panel.querySelector('.comment-emoji-tab.active');
      var tabName = activeTab ? activeTab.getAttribute('data-tab') : 'emoji';
      if (tabName === 'kaomoji') {
        this._ensureKaomoji();
      } else if (tabName === 'owo') {
        this._ensureOwo();
      } else if (tabName === 'emoji') {
        this._ensureEmoji();
      }
    } else {
      this.panel.hidden = true;
      this.trigger.setAttribute('aria-expanded', 'false');
    }
  },

  _switchTab(name) {
    var panel = this.panel;
    if (!panel) return;
    Utils.$$('.comment-emoji-tab', panel).forEach(function (tab) {
      var active = tab.getAttribute('data-tab') === name;
      tab.classList.toggle('active', active);
      tab.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    Utils.$$('.comment-emoji-pane', panel).forEach(function (pane) {
      pane.hidden = pane.getAttribute('data-pane') !== name;
    });
    if (name === 'emoji') {
      this._ensureEmoji();
    } else if (name === 'kaomoji') {
      this._ensureKaomoji();
    } else if (name === 'owo') {
      this._ensureOwo();
    }
  },

  _ensureEmoji() {
    var panel = this.panel;
    if (!panel || panel._emojiCatsBuilt) return;
    var catsWrap = panel.querySelector('.comment-emoji-cats');
    var grid = panel.querySelector('.comment-emoji-grid');
    if (!catsWrap || !grid) return;
    panel._emojiCatsBuilt = true;
    var frag = document.createDocumentFragment();
    COMMENT_EMOJI_CATEGORIES.forEach(function (cat, index) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'comment-emoji-cat' + (index === 0 ? ' active' : '');
      btn.setAttribute('data-cat', cat.key);
      btn.setAttribute('role', 'tab');
      btn.setAttribute('aria-selected', index === 0 ? 'true' : 'false');
      btn.textContent = cat.label;
      frag.appendChild(btn);
    });
    catsWrap.appendChild(frag);
    this._renderEmojiCategory(COMMENT_EMOJI_CATEGORIES[0].key);
  },

  _renderEmojiCategory(key) {
    var panel = this.panel;
    if (!panel) return;
    var grid = panel.querySelector('.comment-emoji-grid');
    if (!grid) return;
    var cat = null;
    for (var i = 0; i < COMMENT_EMOJI_CATEGORIES.length; i++) {
      if (COMMENT_EMOJI_CATEGORIES[i].key === key) {
        cat = COMMENT_EMOJI_CATEGORIES[i];
        break;
      }
    }
    if (!cat) {
      cat = COMMENT_EMOJI_CATEGORIES[0];
    }
    panel._activeEmojiCat = cat.key;
    Utils.$$('.comment-emoji-cat', panel).forEach(function (btn) {
      var active = btn.getAttribute('data-cat') === cat.key;
      btn.classList.toggle('active', active);
      btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    grid.innerHTML = '';
    var frag = document.createDocumentFragment();
    cat.items.forEach(function (emoji) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'comment-emoji-item';
      btn.setAttribute('data-emoji', emoji);
      btn.setAttribute('title', emoji);
      btn.setAttribute('aria-label', emoji);
      btn.textContent = emoji;
      frag.appendChild(btn);
    });
    grid.appendChild(frag);
  },

  _ensureKaomoji() {
    var panel = this.panel;
    if (!panel || panel._kaomojiBuilt) return;
    var list = panel.querySelector('.comment-kaomoji-list');
    if (!list) return;
    panel._kaomojiBuilt = true;
    var frag = document.createDocumentFragment();
    COMMENT_KAOMOJI.forEach(function (kaomoji) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'comment-kaomoji-item';
      btn.setAttribute('data-kaomoji', kaomoji);
      btn.setAttribute('title', kaomoji);
      btn.textContent = kaomoji;
      frag.appendChild(btn);
    });
    list.appendChild(frag);
  },

  _ensureOwo() {
    var panel = this.panel;
    if (!panel || panel._owoBuilt) return;
    var foldersWrap = panel.querySelector('.comment-owo-folders');
    var grid = panel.querySelector('.comment-owo-grid');
    if (!foldersWrap || !grid) return;
    var apiUrl = panel.getAttribute('data-owo-api') || '';
    if (!apiUrl) {
      panel._owoBuilt = true;
      this._renderOwoMessage(panel, '未配置表情数据');
      return;
    }
    if (this.owoCache[apiUrl]) {
      panel._owoBuilt = true;
      this._renderOwo(panel, this.owoCache[apiUrl]);
      return;
    }
    panel._owoBuilt = true;
    this._renderOwoMessage(panel, '加载中...');
    var self = this;
    fetch(apiUrl, { credentials: 'same-origin' })
      .then(function (res) {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
      })
      .then(function (data) {
        if (!data || typeof data !== 'object' || Array.isArray(data)) {
          throw new Error('Invalid OwO data');
        }
        self.owoCache[apiUrl] = data;
        if (self.panel !== panel) return;
        self._renderOwo(panel, data);
      })
      .catch(function () {
        if (self.panel !== panel) return;
        panel._owoBuilt = false;
        self._renderOwoMessage(panel, '表情加载失败，请重试');
      });
  },

  _renderOwo(panel, data) {
    var foldersWrap = panel.querySelector('.comment-owo-folders');
    if (!foldersWrap) return;
    var folders = Object.keys(data);
    foldersWrap.innerHTML = '';
    if (!folders.length) {
      panel._owoData = {};
      this._renderOwoMessage(panel, '暂无可用表情');
      return;
    }
    var frag = document.createDocumentFragment();
    folders.forEach(function (folder, index) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'comment-owo-folder' + (index === 0 ? ' active' : '');
      btn.setAttribute('data-folder', folder);
      btn.setAttribute('role', 'tab');
      btn.setAttribute('aria-selected', index === 0 ? 'true' : 'false');
      btn.textContent = folder;
      frag.appendChild(btn);
    });
    foldersWrap.appendChild(frag);
    panel._owoData = data;
    this._renderOwoFolder(folders[0], panel);
  },

  _renderOwoFolder(folder, panel) {
    panel = panel || this.panel;
    if (!panel) return;
    var data = panel._owoData;
    if (!data || !data[folder]) return;
    var pkg = data[folder];
    var items = pkg && Array.isArray(pkg.container) ? pkg.container : [];
    var type = pkg && pkg.type ? pkg.type : 'image';
    Utils.$$('.comment-owo-folder', panel).forEach(function (btn) {
      var active = btn.getAttribute('data-folder') === folder;
      btn.classList.toggle('active', active);
      btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    var grid = panel.querySelector('.comment-owo-grid');
    if (!grid) return;
    grid.innerHTML = '';
    if (!items.length) {
      this._renderOwoMessage(panel, '暂无可用表情');
      return;
    }
    var frag = document.createDocumentFragment();
    for (var i = 0; i < items.length; i++) {
      var item = items[i];
      if (!item || typeof item !== 'object') continue;
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'comment-owo-item';
      var text = item.text || '';
      var value = item.data || '';
      if (type === 'image') {
        var img = document.createElement('img');
        img.alt = text;
        img.loading = 'lazy';
        img.decoding = 'async';
        img.draggable = false;
        img.referrerPolicy = 'no-referrer';
        img.src = this._resolveOwoSrc(panel, item);
        btn.appendChild(img);
        if (!value) {
          value = text ? '::(' + text + ')' : '';
        }
      } else {
        btn.textContent = item.icon || text;
        value = item.icon || text;
      }
      if (!value) continue;
      btn.setAttribute('data-owo', value);
      btn.setAttribute('title', text || value);
      btn.setAttribute('aria-label', text || value);
      frag.appendChild(btn);
    }
    grid.appendChild(frag);
  },

  _renderOwoMessage(panel, text) {
    var grid = panel.querySelector('.comment-owo-grid');
    if (!grid) return;
    grid.innerHTML = '';
    var empty = document.createElement('div');
    empty.className = 'comment-emoji-empty';
    empty.textContent = text;
    grid.appendChild(empty);
  },

  _getThemeUrl(panel) {
    var themeUrl = panel.getAttribute('data-theme-url') || '';
    if (!themeUrl) {
      var api = panel.getAttribute('data-owo-api') || '';
      themeUrl = api.replace(/\/libs\/OwoApi\.php(?:\?.*)?$/, '');
    }
    return themeUrl.replace(/\/+$/, '');
  },

  _resolveOwoSrc(panel, item) {
    if (!item) return '';
    var icon = '';
    if (typeof item === 'string') {
      icon = item;
    } else {
      icon = item.icon || item.upyun || '';
    }
    var iconPath = String(icon || '');
    if (!iconPath) return '';
    if (/^(?:https?:)?\/\//i.test(iconPath) || iconPath.charAt(0) === '/') {
      return iconPath;
    }
    var themeUrl = this._getThemeUrl(panel);
    return themeUrl + '/' + iconPath.replace(/^\/+/, '');
  },

  _switchOwoFolder(folder) {
    this._renderOwoFolder(folder);
  },

  _insert(text) {
    if (!text) return;
    var textarea = Utils.$('#comment-form-textarea') || this.textarea;
    if (!textarea) return;
    this.textarea = textarea;
    var start = typeof textarea.selectionStart === 'number' ? textarea.selectionStart : textarea.value.length;
    var end = typeof textarea.selectionEnd === 'number' ? textarea.selectionEnd : textarea.value.length;
    var value = textarea.value;
    textarea.value = value.slice(0, start) + text + value.slice(end);
    var pos = start + text.length;
    try {
      textarea.selectionStart = pos;
      textarea.selectionEnd = pos;
    } catch (err) {}
    textarea.focus();
    if (typeof Event === 'function') {
      textarea.dispatchEvent(new Event('input', { bubbles: true }));
    }
  }
};

// ============================================================
// 19. Snackbar 提示管理器
// ============================================================
const SnackbarManager = {
  container: null,

  init() {
    this.container = document.querySelector('.snackbar-container');
  },

  show(message, type = 'info', duration = 2500) {
    if (!this.container) this.init();
    const iconMap = {
      info: 'M12 22C6.47715 22 2 17.5228 2 12 2 6.47715 6.47715 2 12 2 17.5228 2 22 6.47715 22 12 22 17.5228 17.5228 22 12 22ZM12 20C16.4183 20 20 16.4183 20 12 20 7.58172 16.4183 4 12 4 7.58172 4 4 7.58172 4 12 4 16.4183 7.58172 20 12 20ZM13 10.5V15H14V17H10V15H11V12.5H10V10.5H13ZM13.5 8C13.5 8.82843 12.8284 9.5 12 9.5 11.1716 9.5 10.5 8.82843 10.5 8 10.5 7.17157 11.1716 6.5 12 6.5 12.8284 6.5 13.5 7.17157 13.5 8Z',
      success: 'M10 15.172L19.192 5.979L20.607 7.393L10 18L3.393 11.393L4.807 9.979L10 15.172Z',
      warning: 'M12.866 3L21.392 18H4.359L12.866 3ZM12.866 5.5L6.428 16H19.179L12.866 5.5ZM11 10H13V14H11V10ZM11 15H13V17H11V15Z',
      danger: 'M12 22C6.47715 22 2 17.5228 2 12C2 6.47715 6.47715 2 12 2C17.5228 2 22 6.47715 22 12C22 17.5228 17.5228 22 12 22ZM12 20C16.4183 20 20 16.4183 20 12 20 7.58172 16.4183 4 12 4 7.58172 4 4 7.58172 4 12 4 16.4183 7.58172 20 12 20ZM11 15H13V17H11V15ZM11 7H13V13H11V7Z'
    };
    const iconId = iconMap[type] || iconMap.info;
    const snackbar = Utils.create('div', { className: `snackbar ${type}` });
    snackbar.innerHTML = `<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="${iconId}"></path></svg><span>${message}</span>`;
    this.container.appendChild(snackbar);
    requestAnimationFrame(() => snackbar.classList.add('show'));
    const remove = () => {
      snackbar.classList.remove('show');
      snackbar.classList.add('is-hiding');
      const cleanup = () => snackbar.remove();
      Utils.once(snackbar, 'animationend', cleanup);
      setTimeout(cleanup, 350);
    };
    snackbar._hideTimer = setTimeout(remove, duration);
    return snackbar;
  },

  /** 立即移除指定 Snackbar（用于页面切换时清理上一页遗留提示） */
  dismiss(snackbar) {
    if (!snackbar) return;
    if (snackbar._hideTimer) {
      clearTimeout(snackbar._hideTimer);
      delete snackbar._hideTimer;
    }
    if (snackbar.parentNode) {
      snackbar.parentNode.removeChild(snackbar);
    }
  }
};

// ============================================================
// 20. 下载管理器（复制提取码）
// ============================================================
const DownloadManager = {
  init() {
    Utils.on(document, 'click', (e) => {
      const btn = e.target.closest('.download-card-btn.copy-btn');
      if (!btn) return;
      const text = btn.dataset.copy;
      if (!text) return;
      e.preventDefault();
      this._copy(btn, text);
    });
  },

  _copy(btn, text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(() => this._feedback(btn), () => this._fallback(btn, text));
    } else {
      this._fallback(btn, text);
    }
  },

  _fallback(btn, text) {
    const ta = Utils.create('textarea', {}, text);
    ta.style.cssText = 'position:fixed;left:-9999px;top:-9999px;opacity:0;';
    document.body.appendChild(ta);
    ta.select();
    try {
      document.execCommand('copy');
      this._feedback(btn);
    } catch (e) {
      console.error('[DownloadManager] copy failed:', e);
    }
    document.body.removeChild(ta);
  },

  _feedback(btn) {
    if (btn._copyTimeout) clearTimeout(btn._copyTimeout);
    btn.classList.add('is-copied');
    btn.innerHTML = '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M10 15.172L19.192 5.979L20.607 7.393L10 18L3.393 11.393L4.807 9.979L10 15.172Z"></path></svg>';
    SnackbarManager.show('复制成功', 'info');
    btn._copyTimeout = setTimeout(() => {
      btn.classList.remove('is-copied');
      btn.innerHTML = '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M7 6V3C7 2.44772 7.44772 2 8 2H20C20.5523 2 21 2.44772 21 3V17C21 17.5523 20.5523 18 20 18H17V21C17 21.5523 16.5523 22 16 22H4C3.44772 22 3 21.5523 3 21V7C3 6.44772 3.44772 6 4 6H7ZM5 8V20H15V8H5ZM17 16H19V4H9V6H16C16.5523 6 17 6.44772 17 7V16Z"></path></svg>';
    }, 2000);
  }
};

// ============================================================
// 21. 代码块复制管理器
// ============================================================
const CodeBlockManager = {
  _bound: false,

  init() {
    if (!this._bound) {
      this._bound = true;
      Utils.on(document, 'click', (e) => {
        const btn = e.target.closest('.code-block-copy');
        if (!btn) return;
        const block = btn.closest('.code-block');
        if (!block) return;
        const code = block.querySelector('pre code');
        if (!code) return;
        this._copy(btn, code.textContent);
      });
    }
  },

  _copy(btn, text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(
        () => this._feedback(btn),
        () => this._fallback(btn, text)
      );
    } else {
      this._fallback(btn, text);
    }
  },

  _fallback(btn, text) {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.cssText = 'position:fixed;opacity:0;pointer-events:none;';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); this._feedback(btn); }
    catch (e) { SnackbarManager.show('复制失败', 'warning'); }
    document.body.removeChild(ta);
  },

  _feedback(btn) {
    if (btn._copyTimeout) clearTimeout(btn._copyTimeout);
    btn.classList.add('is-copied');
    btn.innerHTML = '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M10 15.172L19.192 5.979L20.607 7.393L10 18L3.393 11.393L4.807 9.979L10 15.172Z"></path></svg><span>已复制</span>';
    SnackbarManager.show('复制成功', 'info');
    btn._copyTimeout = setTimeout(() => {
      btn.classList.remove('is-copied');
      btn.innerHTML = '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M7 6V3C7 2.44772 7.44772 2 8 2H20C20.5523 2 21 2.44772 21 3V17C21 17.5523 20.5523 18 20 18H17V21C17 21.5523 16.5523 22 16 22H4C3.44772 22 3 21.5523 3 21V7C3 6.44772 3.44772 6 4 6H7ZM5 8V20H15V8H5ZM17 16H19V4H9V6H16C16.5523 6 17 6.44772 17 7V16Z"></path></svg><span>复制</span>';
    }, 2000);
  }
};

// ============================================================
// 22. GitHub 卡片管理器
// ============================================================
const GitHubCardManager = {
  init() {
    const cards = Utils.$$('[data-repo]');
    if (cards.length === 0) return;
    cards.forEach((card) => {
      const repo = card.dataset.repo;
      if (!repo) return;
      if (card.tagName === 'A') {
        if (!card.getAttribute('href')) {
          card.href = `https://github.com/${repo}`;
        }
        if (!card.target) card.target = '_blank';
        if (!card.rel) card.rel = 'noopener noreferrer';
      }
      // 后端已通过缓存生成完整 HTML，跳过前端请求
      if (card.dataset.cached === 'true') return;
      this._fetch(card, repo);
    });
  },

  async _fetch(card, repo) {
    card.classList.add('is-loading');
    try {
      var api = window.GITHUB_CARD_API || './libs/Github.php';
      var url = api + '?repo=' + encodeURIComponent(repo);
      const res = await fetch(url);
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      const json = await res.json();
      if (json.code !== 0) throw new Error(json.error || 'API error');
      this._render(card, json.data);
    } catch (err) {
      console.warn(`[GitHubCardManager] failed to fetch ${repo}:`, err.message);
    } finally {
      card.classList.remove('is-loading');
    }
  },

  _render(card, data) {
    const starsEl = card.querySelector('[data-stat="stars"]');
    const forksEl = card.querySelector('[data-stat="forks"]');
    const langDot = card.querySelector('.github-card-lang-dot');
    const langName = card.querySelector('.github-card-lang-name');
    const descEl = card.querySelector('.github-card-desc');
    const ownerEl = card.querySelector('.github-card-owner');
    const nameEl = card.querySelector('.github-card-name');
    if (starsEl) starsEl.textContent = this._format(data.stargazers_count || 0);
    if (forksEl) forksEl.textContent = this._format(data.forks_count || 0);
    if (data.language) {
      if (langDot) langDot.style.setProperty('--lang-color', this._langColor(data.language));
      if (langName) langName.textContent = data.language;
    }
    if (descEl) descEl.textContent = data.description || '';
    if (ownerEl) ownerEl.textContent = data.owner || '';
    if (nameEl) nameEl.textContent = data.name || '';
  },

  _format(n) {
    return n >= 1000 ? (n / 1000).toFixed(1).replace(/\.0$/, '') + 'k' : String(n);
  },

  _langColor(lang) {
    const map = {
      'JavaScript': '#f1e05a', 'TypeScript': '#3178c6', 'HTML': '#e34c26',
      'CSS': '#563d7c', 'PHP': '#4F5D95', 'Python': '#3572A5',
      'Java': '#b07219', 'Go': '#00ADD8', 'Rust': '#dea584',
      'Ruby': '#701516', 'C': '#555555', 'C++': '#f34b7d',
      'C#': '#178600', 'Swift': '#ffac45', 'Kotlin': '#A97BFF',
      'Vue': '#41b883', 'React': '#61dafb', 'Shell': '#89e051'
    };
    return map[lang] || '#8b949e';
  }
};

// ============================================================
// 23. B站卡片管理器
// ============================================================
const BiliCardManager = {
  API_ENDPOINT: window.BILI_CARD_API || './libs/BiliBili.php',

  // 负缓存：记录已确认失效的视频 ID，避免短期内重复请求 API
  NEG_CACHE_KEY: 'xpro_bili_neg_cache',
  NEG_CACHE_TTL: 10 * 60 * 1000,      // 10 分钟
  NEG_CACHE_TTL_AUDIT: 2 * 60 * 1000, // 2 分钟（审核中可能很快恢复，TTL 更短）

  init() {
    const cards = Utils.$$('[data-bvid], [data-aid]');
    if (cards.length === 0) return;

    const negCache = this._getNegCache();
    let negCacheDirty = false;

    cards.forEach(card => {
      // 后端已通过缓存生成完整 HTML，跳过前端请求
      if (card.dataset.cached === 'true') return;

      const bvid = card.dataset.bvid;
      const aid = card.dataset.aid;
      if (!bvid && !aid) return;

      const key = bvid ? 'bv:' + bvid : 'av:' + aid;

      // 命中负缓存：直接渲染错误卡片，不发请求
      const hit = negCache[key];
      if (hit) {
        if (hit.expires > Date.now()) {
          this._renderError(card, { bvid, aid }, hit.message || '视频不存在或已失效');
          return;
        }
        // 过期条目顺手清理
        delete negCache[key];
        negCacheDirty = true;
      }

      if (bvid) this._fetch(card, { bvid });
      else this._fetch(card, { aid });
    });

    if (negCacheDirty) this._setNegCache(negCache);
  },

  /* ---------------- 负缓存读写 ---------------- */

  _getNegCache() {
    try {
      const raw = localStorage.getItem(this.NEG_CACHE_KEY);
      const parsed = raw ? JSON.parse(raw) : {};
      return (parsed && typeof parsed === 'object') ? parsed : {};
    } catch (e) {
      return {};
    }
  },

  _setNegCache(cache) {
    try {
      localStorage.setItem(this.NEG_CACHE_KEY, JSON.stringify(cache));
    } catch (e) {
      /* 忽略 quota 超限等错误 */
    }
  },

  _markNegCache(params, message, ttl) {
    const key = params.bvid ? 'bv:' + params.bvid : (params.aid ? 'av:' + params.aid : '');
    if (!key) return;
    const cache = this._getNegCache();
    cache[key] = {
      message: message || '视频不存在或已失效',
      expires: Date.now() + (ttl || this.NEG_CACHE_TTL)
    };
    this._setNegCache(cache);
  },

  _clearNegCache(params) {
    const key = params.bvid ? 'bv:' + params.bvid : (params.aid ? 'av:' + params.aid : '');
    if (!key) return;
    const cache = this._getNegCache();
    if (cache[key]) {
      delete cache[key];
      this._setNegCache(cache);
    }
  },

  /* ---------------- 数据请求 ---------------- */

  async _fetch(card, params) {
    card.classList.add('is-loading');
    try {
      const base = card.dataset.api || this.API_ENDPOINT;
      const url = new URL(base, window.location.origin);
      if (params.bvid) url.searchParams.set('bv', params.bvid);
      else if (params.aid) url.searchParams.set('av', params.aid);

      const res = await fetch(url);
      if (!res.ok) throw new Error(`HTTP ${res.status}`);

      const json = await res.json();

      // 成功：渲染数据，并清除可能残留的负缓存
      if (json.code === 0) {
        this._render(card, json.data);
        this._clearNegCache(params);
        return;
      }

      // 视频本身已失效/不可见/审核中：属于"确定性失败"，写负缓存
      if (json.code === -404 || json.code === 62002 || json.code === 62004) {
        let msg, ttl;
        switch (json.code) {
          case -404:
            msg = '视频不存在或已被删除';
            ttl = this.NEG_CACHE_TTL;
            break;
          case 62002:
            msg = '视频不可见（可能已设为私密或仅粉丝可见）';
            ttl = this.NEG_CACHE_TTL;
            break;
          case 62004:
            msg = '视频正在审核中';
            ttl = this.NEG_CACHE_TTL_AUDIT; // 审核结束后可能恢复，TTL 更短
            break;
        }
        this._renderError(card, params, msg);
        this._markNegCache(params, msg, ttl);
        return;
      }

      // 其他业务错误（风控 -412、-352 等）：不写负缓存，下次还能重试
      throw new Error(json.message || `API error: ${json.code}`);
    } catch (err) {
      console.warn('[BiliCardManager] fetch failed:', err.message);
      this._renderError(card, params, '暂时无法获取视频信息');
    } finally {
      card.classList.remove('is-loading');
    }
  },

  /* ---------------- 渲染 ---------------- */

  _renderError(card, params, message) {
    const id = params.bvid ? params.bvid : 'av' + params.aid;
    const tip = message || '视频不存在或已失效';
    card.outerHTML = '<div class="bili-card" style="border-color:var(--danger);">'
      + '<p class="bili-card-desc">哔哩哔哩错误：' + tip + '（' + id + '）</p>'
      + '</div>';
  },

  _render(card, data) {
    const coverImg = card.querySelector('.bili-card-cover img');
    if (coverImg && data.pic) {
      coverImg.src = data.pic;
    }
    const dur = card.querySelector('.bili-card-duration');
    if (dur && data.duration) {
      dur.textContent = this._formatDuration(data.duration);
    }
    const title = card.querySelector('.bili-card-title');
    if (title && data.title) title.textContent = data.title;
    const desc = card.querySelector('.bili-card-desc');
    if (desc && data.desc) desc.textContent = data.desc;
    const upName = card.querySelector('.bili-card-up-name');
    if (upName && data.up_name) upName.textContent = data.up_name;
    const upAvatar = card.querySelector('.bili-card-up-avatar img');
    if (upAvatar && data.up_face) upAvatar.src = data.up_face;
    const upTime = card.querySelector('.bili-card-up-time');
    if (upTime && data.pubdate) {
      const date = new Date(data.pubdate * 1000);
      upTime.textContent = this._formatDate(date);
    }
    const statNums = card.querySelectorAll('.bili-card-stat-num');
    if (statNums.length >= 4) {
      const view = data.view ?? 0;
      const danmaku = data.danmaku ?? 0;
      const like = data.like ?? 0;
      const coin = data.coin ?? 0;
      statNums[0].textContent = this._formatCount(view);
      statNums[1].textContent = this._formatCount(danmaku);
      statNums[2].textContent = this._formatCount(like);
      statNums[3].textContent = this._formatCount(coin);
    }
  },

  /* ---------------- 格式化工具 ---------------- */

  _formatDuration(seconds) {
    const m = Math.floor(seconds / 60);
    const s = Math.floor(seconds % 60);
    return `${m}:${s.toString().padStart(2, '0')}`;
  },

  _formatDate(date) {
    var y = date.getFullYear();
    var m = (date.getMonth() + 1).toString().padStart(2, '0');
    var d = date.getDate().toString().padStart(2, '0');
    return y + '-' + m + '-' + d;
  },

  _formatCount(n) {
    if (n >= 10000) return (n / 10000).toFixed(1) + '万';
    if (n >= 1000) return (n / 1000).toFixed(1) + '千';
    return String(n);
  }
};

// ============================================================
// 25. 音乐播放器管理器
// ============================================================
const MusicPlayerManager = {
  _current: null,
  _registry: new Set(),
  _observer: null,

  _formatTime(sec) {
    if (!isFinite(sec) || sec < 0) return '--:--';
    const m = Math.floor(sec / 60);
    const s = Math.floor(sec % 60);
    return m.toString().padStart(2, '0') + ':' + s.toString().padStart(2, '0');
  },

  init() {
    // PJAX 重新初始化：销毁旧实例以防止内存泄漏
    if (this._observer) {
      this._observer.disconnect();
      this._observer = null;
    }
    this._destroyAll();
    const cards = Utils.$$('[data-music-player]');
    if (cards.length === 0) return;
    cards.forEach((card) => this._setup(card));
    this._observeMetadata(cards);
    Utils.on(window, 'beforeunload', () => {
      this._registry.forEach((card) => this._destroy(card));
    });
  },

  _setup(card) {
    const audio    = Utils.$('audio', card);
    const button   = Utils.$('.music-card-play', card);
    const track    = Utils.$('.music-card-track', card);
    const fill     = Utils.$('.music-card-fill', card);
    const curEl    = Utils.$('.music-card-current', card);
    const durEl    = Utils.$('.music-card-duration', card);
    const src      = card.dataset.audio;
    if (!audio || !button || !track || !fill) return;

    // 无音源：降级为不可播放状态，避免按钮点击无反应
    if (!src) {
      this._setState(card, 'is-error');
      button.disabled = true;
      button.setAttribute('aria-label', '暂无音源');
      if (durEl) durEl.textContent = '--:--';
      if (curEl) curEl.textContent = '--:--';
      card._musicPlayer = {
        audio, button, track, fill, curEl, durEl,
        triedPlay: false, playErrorHandled: true, refreshCount: 99
      };
      this._registry.add(card);
      return;
    }

    audio.preload = 'none';
    audio.src = src;
    if (durEl) durEl.textContent = '-:--';
    let dragging = false;
    let dragPercent = 0;
    let activePointerId = null;
    Utils.on(button, 'click', () => this._toggle(card));
    Utils.on(audio, 'play',           () => {
      this._setState(card, 'is-playing');
      this._updateAria(card, true);
      if (card._musicPlayer) {
        card._musicPlayer.playErrorHandled = false;
        SnackbarManager.show(`开始播放 ${this._getTitle(card)}`, 'info');
      }
    });
    Utils.on(audio, 'pause',          () => {
      this._clearState(card, 'is-playing');
      this._updateAria(card, false);
    });
    Utils.on(audio, 'ended',          () => {
      this._clearState(card, 'is-playing');
      this._setProgress(card, 0);
      if (curEl) curEl.textContent = '00:00';
    });
    Utils.on(audio, 'waiting',        () => this._setState(card, 'is-loading'));
    Utils.on(audio, 'canplay',        () => this._clearState(card, 'is-loading'));
    Utils.on(audio, 'error',          () => {
      this._handleError(card);
      const ref = card._musicPlayer;
      if (ref?.triedPlay && !ref.playErrorHandled) {
        ref.playErrorHandled = true;
        // 平台歌曲链接过期 / 本地文件缺失：自动重新获取并继续播放（最多重试 2 次）
        if (card.dataset.source && card.dataset.id && (ref.refreshCount || 0) < 2) {
          const isLocal = this._isLocalAudio(audio.src);
          SnackbarManager.show(
            isLocal ? '本地音频不可用，正在重新获取…' : '链接失效，正在刷新…',
            'info'
          );
          this._refreshSource(card);
        } else {
          SnackbarManager.show('链接失效', 'warning');
        }
      }
    });
    Utils.on(audio, 'loadedmetadata', () => {
      if (durEl) durEl.textContent = this._formatTime(audio.duration);
    });
    Utils.on(audio, 'timeupdate',     () => {
      if (dragging) return;
      this._setProgress(card, this._safeRatio(audio.currentTime, audio.duration));
      if (curEl) curEl.textContent = this._formatTime(audio.currentTime);
    });
    const updateProgressUI = (ratio) => {
      const pct = (ratio * 100).toFixed(2) + '%';
      track.style.setProperty('--progress', pct);
      track.setAttribute('aria-valuenow', Math.round(ratio * 100));
      const dur = isFinite(audio.duration) ? audio.duration : 0;
      if (curEl) curEl.textContent = this._formatTime(ratio * dur);
    };
    const updateProgressFromEvent = (e) => {
      const rect = track.getBoundingClientRect();
      if (rect.width <= 0) return;
      const x = Math.max(0, Math.min(rect.width, e.clientX - rect.left));
      dragPercent = x / rect.width;
      updateProgressUI(dragPercent);
    };
    const applySeek = () => {
      if (isFinite(audio.duration) && audio.duration > 0) {
        audio.currentTime = dragPercent * audio.duration;
      }
    };
    const setDragging = (on) => {
      dragging = on;
      track.classList.toggle('is-dragging', on);
    };
    const endDrag = (e) => {
      if (!dragging || (e && e.pointerId !== activePointerId)) return;
      activePointerId = null;
      setDragging(false);
      applySeek();
    };
    Utils.on(track, 'pointerdown', (e) => {
      if (dragging) return;
      if (e.pointerType === 'mouse' && e.button !== 0) return;
      e.preventDefault();
      activePointerId = e.pointerId;
      try {
        track.setPointerCapture(e.pointerId);
      } catch (err) {
        // 部分环境不支持指针捕获，忽略并继续使用普通事件
      }
      setDragging(true);
      updateProgressFromEvent(e);
    });
    Utils.on(track, 'pointermove', (e) => {
      if (!dragging || e.pointerId !== activePointerId) return;
      updateProgressFromEvent(e);
    });
    Utils.on(track, 'pointerup', endDrag);
    Utils.on(track, 'pointercancel', endDrag);
    Utils.on(track, 'lostpointercapture', endDrag);
    Utils.on(track, 'click', (e) => {
      if (dragging) return;
      this._seek(card, this._ratioFromEvent(track, e));
    });
    Utils.on(button, 'keydown', (e) => {
      if (e.key !== 'Enter' && e.key !== ' ') return;
      e.preventDefault();
      this._toggle(card);
    });
    Utils.on(track, 'keydown', (e) => {
      if (!isFinite(audio.duration)) return;
      const step = e.shiftKey ? 30 : 5;
      if (e.key === 'ArrowRight') { e.preventDefault(); audio.currentTime = Math.min(audio.duration, audio.currentTime + step); }
      if (e.key === 'ArrowLeft')  { e.preventDefault(); audio.currentTime = Math.max(0, audio.currentTime - step); }
      if (e.key === ' ')          { e.preventDefault(); this._toggle(card); }
      if (e.key === 'Home')       { e.preventDefault(); audio.currentTime = 0; }
      if (e.key === 'End')        { e.preventDefault(); audio.currentTime = audio.duration; }
    });
    this._registry.add(card);
    card._musicPlayer = { audio, button, track, fill, curEl, durEl, triedPlay: false, playErrorHandled: false, refreshCount: 0, metaRequested: false };
  },

  /**
   * 卡片接近视口时再加载音频元数据
   * 未播放时也能显示总时长与进度条，同时首屏不产生音频请求
   */
  _observeMetadata(cards) {
    if (this._observer) {
      this._observer.disconnect();
      this._observer = null;
    }
    if (!('IntersectionObserver' in window)) {
      cards.forEach((card) => this._loadMetadata(card));
      return;
    }
    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        observer.unobserve(entry.target);
        this._loadMetadata(entry.target);
      });
    }, { rootMargin: '300px 0px', threshold: 0 });
    this._observer = observer;
    cards.forEach((card) => {
      if (!card._musicPlayer || !card.dataset.audio) return;
      observer.observe(card);
    });
  },

  _loadMetadata(card) {
    const ref = card._musicPlayer;
    if (!ref || ref.metaRequested || !card.dataset.audio) return;
    ref.metaRequested = true;
    const audio = ref.audio;
    if (audio.readyState >= 1) return;
    audio.preload = 'metadata';
    try {
      audio.load();
    } catch (e) {
      // 忽略元数据加载异常
    }
  },

  _safeRatio(cur, dur) {
    if (!isFinite(dur) || dur <= 0) return 0;
    return Math.max(0, Math.min(1, cur / dur));
  },

  _ratioFromEvent(track, e) {
    const rect = track.getBoundingClientRect();
    const x = (e.clientX - rect.left);
    return Math.max(0, Math.min(1, x / rect.width));
  },

  _setProgress(card, ratio) {
    const ref = card._musicPlayer;
    if (!ref) return;
    const pct = (ratio * 100).toFixed(2) + '%';
    ref.track.style.setProperty('--progress', pct);
    ref.track.setAttribute('aria-valuenow', Math.round(ratio * 100));
    if (ref.curEl) ref.curEl.textContent = this._formatTime(ratio * (ref.audio.duration || 0));
  },

  _seek(card, ratio) {
    const ref = card._musicPlayer;
    if (!ref || !isFinite(ref.audio.duration)) return;
    ref.audio.currentTime = ratio * ref.audio.duration;
    this._setProgress(card, ratio);
  },

  _toggle(card) {
    const ref = card._musicPlayer;
    if (!ref) return;
    if (ref.audio.paused) this._play(card);
    else                  this._pause(card);
  },

  _play(card) {
    if (this._current && this._current !== card) this._pause(this._current, true);
    const ref = card._musicPlayer;
    if (!ref) return;
    ref.triedPlay = true;
    ref.playErrorHandled = false;
    ref.metaRequested = true;
    const p = ref.audio.play();
    if (p && typeof p.catch === 'function') {
      p.catch(() => {
        this._handleError(card);
        if (!ref.playErrorHandled) {
          ref.playErrorHandled = true;
          // 平台歌曲链接失效 / 本地文件缺失：自动重新获取并继续播放（最多重试 2 次）
          if (card.dataset.source && card.dataset.id && (ref.refreshCount || 0) < 2) {
            const isLocal = this._isLocalAudio(ref.audio.src);
            SnackbarManager.show(
              isLocal ? '本地音频不可用，正在重新获取…' : '链接失效，正在刷新…',
              'info'
            );
            this._refreshSource(card);
          } else {
            SnackbarManager.show('歌曲加载失败', 'danger');
          }
        }
      });
    }
    this._current = card;
  },

  _pause(card, silent = false) {
    const ref = card._musicPlayer;
    if (!ref) return;
    ref.audio.pause();
    if (this._current === card) this._current = null;
    if (!silent) SnackbarManager.show('已暂停播放歌曲', 'info');
  },

  _getTitle(card) {
    const titleEl = Utils.$('.music-card-title', card);
    return titleEl ? titleEl.textContent.trim() : '歌曲';
  },

  /**
   * 判断当前音源是否为本地缓存文件
   * 后端本地下载统一落在 /libs/cache/music/ 下，按路径片段识别
   */
  _isLocalAudio(src) {
    if (!src) return false;
    try {
      const url = new URL(src, window.location.href);
      return /\/cache\/music\//.test(url.pathname);
    } catch (e) {
      return false;
    }
  },

  _setState(card, cls)    { card.classList.add(cls); },
  _clearState(card, cls)  { card.classList.remove(cls); },

  _handleError(card) {
    this._setState(card, 'is-error');
    this._clearState(card, 'is-playing');
    this._clearState(card, 'is-loading');
  },

  /**
   * 平台歌曲链接过期 / 本地文件缺失时重新获取并继续播放
   * 记住当前播放位置，新链接加载后跳回并自动播放
   *
   * 后端 refreshMusicUrl 默认 sync=true：同步下载完成后再返回，
   * 前端拿到的一定是本地 URL 或有效的远程 URL，避免循环失败。
   */
  _refreshSource(card) {
    const ref = card._musicPlayer;
    const source = card.dataset.source;
    const id = card.dataset.id;
    if (!ref || !source || !id) return;
    ref.refreshCount = (ref.refreshCount || 0) + 1;
    const resumeTime = (isFinite(ref.audio.currentTime) && ref.audio.currentTime > 0)
      ? ref.audio.currentTime : 0;
    const oldSrc = ref.audio.src;

    fetch('/?action=refreshMusic&source=' + encodeURIComponent(source) + '&id=' + encodeURIComponent(id), { cache: 'no-store' })
      .then((res) => res.json())
      .then((json) => {
        if (json.code !== 0 || !json.data || !json.data.url) {
          SnackbarManager.show('链接刷新失败', 'warning');
          return;
        }
        const data = json.data;
        const newSrc = new URL(data.url, window.location.href).href;

        const resume = () => {
          ref.audio.removeEventListener('loadedmetadata', resume);
          if (resumeTime > 0 && isFinite(ref.audio.duration) && ref.audio.duration > 0) {
            ref.audio.currentTime = Math.min(resumeTime, Math.max(0, ref.audio.duration - 1));
          }
          ref.audio.play().catch(() => {
            if (!ref.playErrorHandled && (ref.refreshCount || 0) < 2) {
              ref.playErrorHandled = true;
              SnackbarManager.show('链接失效，正在刷新…', 'info');
              this._refreshSource(card);
            }
          });
        };
        ref.audio.addEventListener('loadedmetadata', resume);

        if (newSrc === oldSrc) {
          // 相同 URL（例如本地文件被重新下载但文件名未变），强制重载
          ref.audio.load();
        } else {
          ref.audio.src = data.url;
          ref.audio.load();
        }

        if (data.pic) {
          const img = Utils.$('.music-card-cover img', card);
          if (img) img.src = data.pic;
        }
      })
      .catch(() => {
        SnackbarManager.show('链接刷新失败', 'warning');
      });
  },

  _updateAria(card, isPlaying) {
    const ref = card._musicPlayer;
    if (!ref) return;
    ref.button.setAttribute('aria-label', isPlaying ? '暂停' : '播放');
  },

  _destroy(card) {
    const ref = card._musicPlayer;
    if (!ref) return;
    try { ref.audio.pause(); ref.audio.src = ''; } catch (e) { /* ignore */ }
    this._registry.delete(card);
    delete card._musicPlayer;
  },

  _destroyAll() {
    this._current = null;
    this._registry.forEach((card) => this._destroy(card));
    this._registry.clear();
  }
};

// ============================================================
// 26. 归档排序管理器
// ============================================================
const ArchiveSortManager = {
  btn: null,
  dropdown: null,
  toolbar: null,
  postsTab: null,
  _clickHandler: null,
  _btnKeyHandler: null,
  _tabClickHandler: null,
  _docClickHandler: null,
  _docKeyHandler: null,

  init() {
    this._unbindEvents();
    this.btn = Utils.$('#archive-sort-btn') || Utils.$('#author-sort-btn');
    this.dropdown = Utils.$('#archive-sort-dropdown') || Utils.$('#author-sort-panel');
    this.toolbar = Utils.$('.archive-toolbar') || Utils.$('.author-tabs[data-sort]');
    this.postsTab = Utils.$('.author-tabs .tab[data-tab="posts"]');
    if (!this.btn || !this.dropdown) return;
    this._bindEvents();
    this._syncPagination();
  },

  _bindEvents() {
    this._clickHandler = (e) => {
      e.preventDefault();
      e.stopPropagation();
      this._toggle();
    };
    this._btnKeyHandler = (e) => {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        e.stopPropagation();
        this._toggle();
      }
    };
    this._tabClickHandler = (e) => {
      const tab = this.postsTab;
      if (!tab) return;
      if (e.target && e.target.closest && e.target.closest('#author-sort-btn')) return;
      if (!tab.classList.contains('is-active')) return;
      e.stopPropagation();
      this._toggle();
    };
    this._docClickHandler = () => this._close();
    this._docKeyHandler = (e) => {
      if (e.key === 'Escape' && this._isOpen()) this._close();
    };

    Utils.on(this.btn, 'click', this._clickHandler);
    Utils.on(this.btn, 'keydown', this._btnKeyHandler);
    if (this.postsTab) Utils.on(this.postsTab, 'click', this._tabClickHandler);
    Utils.on(document, 'click', this._docClickHandler);
    Utils.on(document, 'keydown', this._docKeyHandler);
  },

  _unbindEvents() {
    if (this._clickHandler) {
      if (this.btn) Utils.off(this.btn, 'click', this._clickHandler);
      this._clickHandler = null;
    }
    if (this._btnKeyHandler) {
      if (this.btn) Utils.off(this.btn, 'keydown', this._btnKeyHandler);
      this._btnKeyHandler = null;
    }
    if (this._tabClickHandler) {
      if (this.postsTab) Utils.off(this.postsTab, 'click', this._tabClickHandler);
      this._tabClickHandler = null;
    }
    if (this._docClickHandler) {
      Utils.off(document, 'click', this._docClickHandler);
      this._docClickHandler = null;
    }
    if (this._docKeyHandler) {
      Utils.off(document, 'keydown', this._docKeyHandler);
      this._docKeyHandler = null;
    }
  },

  _toggle() {
    if (!this.dropdown || !this.btn) return;
    const willOpen = !this._isOpen();
    this.dropdown.classList.toggle('open', willOpen);
    this.btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
  },

  _close() {
    if (!this.dropdown || !this.btn) return;
    this.dropdown.classList.remove('open');
    this.btn.setAttribute('aria-expanded', 'false');
  },

  _isOpen() {
    return this.dropdown ? this.dropdown.classList.contains('open') : false;
  },

  _syncPagination() {
    if (!this.toolbar) return;
    const sort = this.toolbar.dataset.sort;
    if (!sort || sort === 'newest') return;

    const pagination = Utils.$('.pagination');
    if (!pagination) return;

    Utils.$$('a', pagination).forEach(link => {
      try {
        const url = new URL(link.href, window.location.href);
        url.searchParams.set('sort', sort);
        link.href = url.toString();
      } catch (e) {
        // ignore malformed URLs
      }
    });
  }
};

// ============================================================
// 26.5 归档页年份导航管理器
// ============================================================
const ArchivesNavManager = {
  _scrollHandler: null,
  _chips: [],
  _sections: [],

  init() {
    this._unbindEvents();
    this._chips = Utils.$$('.archives-year-chip');
    if (this._chips.length === 0) return;

    this._sections = [];
    this._chips.forEach((chip) => {
      const href = chip.getAttribute('href') || '';
      if (href.charAt(0) !== '#') return;
      const el = document.getElementById(href.slice(1));
      if (el) this._sections.push({ chip, el });
    });
    if (this._sections.length === 0) return;

    this._scrollHandler = () => this._update();
    Utils.on(window, 'scroll', this._scrollHandler, { passive: true });
    this._update();
  },

  _unbindEvents() {
    if (this._scrollHandler) {
      Utils.off(window, 'scroll', this._scrollHandler);
      this._scrollHandler = null;
    }
  },

  _update() {
    if (this._sections.length === 0) return;
    const doc = document.documentElement;
    const atBottom = window.innerHeight + window.scrollY >= doc.scrollHeight - 4;
    let current = this._sections[0];
    if (atBottom) {
      /* 页面已滚动到底部时，最后一年可能无法到达顶部阈值，直接高亮最后一年 */
      current = this._sections[this._sections.length - 1];
    } else {
      this._sections.forEach((item) => {
        if (item.el.getBoundingClientRect().top <= 120) {
          current = item;
        }
      });
    }
    this._chips.forEach((chip) => chip.classList.remove('is-active'));
    current.chip.classList.add('is-active');
  }
};

// ============================================================
// 27. 作者页编辑资料模态框管理器
// ============================================================
const ProfileModalManager = {
  init() {
    this._bindEvents();
    this._updateCount();
  },

  _bindEvents() {
    if (this._eventsBound) return;
    this._eventsBound = true;

    // 使用事件委托，避免 PJAX 替换 DOM 后事件失效
    Utils.on(document, 'click', (e) => {
      const openBtn = e.target.closest('.author-actions .btn-outline');
      if (openBtn) {
        e.preventDefault();
        this.open();
        return;
      }

      const modal = Utils.$('#profile-modal');
      if (!modal || !modal.classList.contains('is-open')) return;

      if (e.target.closest('.profile-modal-backdrop') || e.target.closest('.profile-modal-close')) {
        e.preventDefault();
        this.close();
      }
    });

    Utils.on(document, 'input', (e) => {
      if (e.target.id === 'profile-bio-input') {
        this._updateCount();
      } else if (e.target.id === 'profile-avatar-input') {
        this._updatePreview(e.target, Utils.$('.profile-modal-avatar'));
      } else if (e.target.id === 'profile-cover-input') {
        this._updatePreview(e.target, Utils.$('.profile-modal-cover img'));
      }
    });

    Utils.on(document, 'keydown', (e) => {
      if (e.key === 'Escape') {
        const modal = Utils.$('#profile-modal');
        if (modal && modal.classList.contains('is-open')) {
          this.close();
        }
      }
    });
  },

  open() {
    const modal = Utils.$('#profile-modal');
    if (!modal) return;
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    setTimeout(() => Utils.$('#profile-name-input')?.focus(), 50);
  },

  close() {
    const modal = Utils.$('#profile-modal');
    if (!modal) return;
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
  },

  _updateCount() {
    const bioInput = Utils.$('#profile-bio-input');
    const charCount = Utils.$('.profile-modal-char-count');
    if (!bioInput || !charCount) return;
    const len = bioInput.value.length;
    charCount.textContent = len + ' / 300';
    charCount.style.color = len > 290 ? 'var(--danger)' : 'var(--text-muted)';
  },

  _updatePreview(input, preview) {
    if (!input || !preview) return;
    const url = input.value.trim();
    if (url) {
      preview.src = url;
    }
  }
};

// ============================================================
// 作者页评论加载更多
// ============================================================
const AuthorCommentsManager = {
  init() {
    this._bindEvents();
  },

  _bindEvents() {
    if (this._eventsBound) return;
    this._eventsBound = true;

    Utils.on(document, 'click', (e) => {
      const btn = e.target.closest('.author-comments-more');
      if (!btn || !btn.closest('.author-tabs-panel')) return;
      e.preventDefault();
      this._loadMore(btn);
    });
  },

  _loadMore(btn) {
    if (btn.disabled || btn.classList.contains('is-loading')) return;

    const url = btn.dataset.url || '';
    const nextPage = parseInt(btn.dataset.nextPage, 10) || 1;
    const totalPages = parseInt(btn.dataset.totalPages, 10) || 1;

    if (!url || nextPage > totalPages) {
      btn.style.display = 'none';
      return;
    }

    btn.disabled = true;
    btn.classList.add('is-loading');

    const fetchUrl = url + (url.includes('?') ? '&' : '?') + 'xpro_ajax=comments';

    fetch(fetchUrl, {
      method: 'GET',
      credentials: 'same-origin',
      headers: {
        'X-Requested-With': 'XMLHttpRequest'
      }
    })
      .then((response) => {
        if (!response.ok) throw new Error('Network response was not ok');
        return response.text();
      })
      .then((html) => {
        const list = btn.previousElementSibling;
        if (!list || !list.classList.contains('author-comments-list')) {
          throw new Error('Comments list container not found');
        }

        const temp = document.createElement('div');
        temp.innerHTML = html;
        const items = temp.querySelectorAll('.comment-item');
        if (items.length === 0) {
          btn.style.display = 'none';
          return;
        }
        items.forEach((item) => list.appendChild(item));

        const newNextPage = nextPage + 1;
        if (newNextPage > totalPages) {
          btn.style.display = 'none';
        } else {
          btn.dataset.nextPage = String(newNextPage);
          const newUrl = url.replace(/([?&])cpage=\d+/, '$1cpage=' + newNextPage);
          btn.dataset.url = newUrl;
          btn.disabled = false;
          btn.classList.remove('is-loading');
        }
      })
      .catch((err) => {
        console.error('[AuthorCommentsManager] Load more failed:', err);
        btn.disabled = false;
        btn.classList.remove('is-loading');
        if (typeof SnackbarManager !== 'undefined') {
          SnackbarManager.show('加载失败，请稍后重试', 'danger');
        }
      });
  }
};

// ============================================================
// 作者页媒体（照片 / 视频切换 + 分页 + 自动加载）
// ============================================================
const AuthorMediaManager = {
  _eventsBound: false,
  _observer: null,
  _frameObserver: null,

  init() {
    if (this._observer) {
      this._observer.disconnect();
      this._observer = null;
    }
    if (this._frameObserver) {
      this._frameObserver.disconnect();
      this._frameObserver = null;
    }
    const root = Utils.$('[data-author-media]');
    if (!root) return;
    this._bindEvents();
    this._bindObserver();
    this._observeFrames(root);
    root.querySelectorAll('[data-media-pane]').forEach((pane) => this._syncUi(pane));
    const activePane = this._activePane(root);
    if (activePane) this._observePane(activePane);
    const panel = root.closest('.tabs-panel');
    if (panel && panel.classList.contains('is-active')) {
      this._maybeAutoLoad(root);
    }
  },

  _bindEvents() {
    if (this._eventsBound) return;
    this._eventsBound = true;
    // 封面图加载失败（如 B 站接口受限）时隐藏图片，露出视频占位背景
    Utils.on(document, 'error', (e) => {
      const target = e.target;
      if (!target || target.tagName !== 'IMG') return;
      if (!target.closest || !target.closest('.author-media-thumb')) return;
      target.style.display = 'none';
    }, true);
    Utils.on(document, 'click', (e) => {
      if (!e.target || !e.target.closest) return;
      const subtab = e.target.closest('[data-media-subtab]');
      if (subtab) {
        e.preventDefault();
        const root = subtab.closest('[data-author-media]');
        if (root) this._switchKind(root, subtab.dataset.mediaSubtab === 'video' ? 'video' : 'image');
        return;
      }
      const moreBtn = e.target.closest('[data-media-more]');
      if (moreBtn) {
        e.preventDefault();
        const pane = moreBtn.closest('[data-media-pane]');
        const root = moreBtn.closest('[data-author-media]');
        if (pane && root) this._loadNext(pane, root);
        return;
      }
      const mediaTab = e.target.closest('.author-tabs .tab[data-tab="media"]');
      if (mediaTab) {
        const group = mediaTab.closest('.author-tabs');
        const mediaRoot = group ? group.querySelector('[data-author-media]') : null;
        if (mediaRoot) {
          setTimeout(() => this._maybeAutoLoad(mediaRoot), 0);
        }
      }
    });
  },

  _bindObserver() {
    if (typeof IntersectionObserver === 'undefined') return;
    this._observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        const pane = entry.target.closest('[data-media-pane]');
        const root = pane ? pane.closest('[data-author-media]') : null;
        if (pane && root && this._activePane(root) === pane) {
          this._maybeAutoLoad(root);
        }
      });
    }, { rootMargin: '400px 0px' });
  },

  _observeFrames(scope) {
    if (!scope) return;
    const frames = Array.from(scope.querySelectorAll('video.author-media-video-frame[data-src]'));
    if (!frames.length) return;
    const load = (video) => {
      const src = video.dataset.src;
      if (!src) return;
      video.removeAttribute('data-src');
      video.src = src;
    };
    if (typeof IntersectionObserver === 'undefined') {
      frames.forEach(load);
      return;
    }
    if (!this._frameObserver) {
      this._frameObserver = new IntersectionObserver((entries, obs) => {
        entries.forEach((entry) => {
          if (!entry.isIntersecting) return;
          obs.unobserve(entry.target);
          load(entry.target);
        });
      }, { rootMargin: '200px 0px' });
    }
    frames.forEach((video) => this._frameObserver.observe(video));
  },

  _observePane(pane) {
    if (!this._observer || !pane) return;
    const sentinel = pane.querySelector('[data-media-sentinel]');
    if (!sentinel) return;
    this._observer.disconnect();
    this._observer.observe(sentinel);
  },

  _activePane(root) {
    return root.querySelector('[data-media-pane]:not([hidden])');
  },

  _getState(pane) {
    if (!pane._xproMediaState) {
      const page = parseInt(pane.dataset.page, 10);
      const pages = parseInt(pane.dataset.pages, 10);
      const total = parseInt(pane.dataset.total, 10);
      pane._xproMediaState = {
        page: Number.isFinite(page) ? page : 0,
        pages: Number.isFinite(pages) ? pages : 0,
        total: Number.isFinite(total) ? total : 0,
        loaded: pane.dataset.loaded === '1',
        loading: false
      };
    }
    return pane._xproMediaState;
  },

  _switchKind(root, kind) {
    root.dataset.kind = kind;
    root.querySelectorAll('[data-media-subtab]').forEach((btn) => {
      const active = btn.dataset.mediaSubtab === kind;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    root.querySelectorAll('[data-media-pane]').forEach((pane) => {
      const active = pane.dataset.mediaPane === kind;
      pane.hidden = !active;
      pane.classList.toggle('is-active', active);
    });
    const pane = root.querySelector('[data-media-pane="' + kind + '"]');
    if (!pane) return;
    this._observePane(pane);
    const st = this._getState(pane);
    if (!st.loaded && st.total > 0) {
      this._loadPage(pane, root, 1);
    } else {
      this._maybeAutoLoad(root);
    }
  },

  _maybeAutoLoad(root) {
    const pane = this._activePane(root);
    if (!pane) return;
    const panel = root.closest('.tabs-panel');
    if (panel && !panel.classList.contains('is-active')) return;
    const st = this._getState(pane);
    if (st.loading || !st.loaded || st.page >= st.pages) return;
    const sentinel = pane.querySelector('[data-media-sentinel]');
    if (!sentinel) return;
    const rect = sentinel.getBoundingClientRect();
    if (rect.top <= window.innerHeight + 400) {
      this._loadNext(pane, root);
    }
  },

  _loadNext(pane, root) {
    const st = this._getState(pane);
    if (st.loading || st.page >= st.pages) return;
    this._loadPage(pane, root, st.page + 1);
  },

  _loadPage(pane, root, page) {
    const st = this._getState(pane);
    if (st.loading) return;
    const baseUrl = root.dataset.url || '';
    if (!baseUrl) return;
    const kind = pane.dataset.mediaPane === 'video' ? 'video' : 'image';
    st.loading = true;
    this._setLoading(pane, true);
    const sep = baseUrl.indexOf('?') === -1 ? '?' : '&';
    const url = baseUrl + sep + 'xpro_ajax=media&mtype=' + kind + '&mpage=' + page;
    fetch(url, {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
      .then((response) => {
        if (!response.ok) throw new Error('HTTP ' + response.status);
        return response.json();
      })
      .then((data) => {
        if (!data || !data.ok) throw new Error('Invalid media response');
        const grid = pane.querySelector('[data-media-grid]');
        if (grid) {
          if (page === 1) {
            grid.innerHTML = '';
          }
          if (data.html) {
            const temp = document.createElement('div');
            temp.innerHTML = data.html;
            const frag = document.createDocumentFragment();
            while (temp.firstChild) frag.appendChild(temp.firstChild);
            grid.appendChild(frag);
          }
          this._observeFrames(grid);
        }
        st.page = parseInt(data.page, 10) || page;
        st.pages = parseInt(data.pages, 10) || st.page;
        st.total = parseInt(data.total, 10) || st.total;
        st.loaded = true;
        st.loading = false;
        pane.dataset.loaded = '1';
        pane.dataset.page = String(st.page);
        pane.dataset.pages = String(st.pages);
        pane.dataset.total = String(st.total);
        this._setLoading(pane, false);
        this._syncUi(pane);
        this._maybeAutoLoad(root);
      })
      .catch((err) => {
        console.error('[AuthorMediaManager] Load failed:', err);
        st.loading = false;
        this._setLoading(pane, false);
        if (typeof SnackbarManager !== 'undefined') {
          SnackbarManager.show('媒体加载失败，请稍后重试', 'danger');
        }
      });
  },

  _setLoading(pane, loading) {
    const btn = pane.querySelector('[data-media-more]');
    if (!btn) return;
    btn.disabled = loading;
    btn.classList.toggle('is-loading', loading);
  },

  _syncUi(pane) {
    const st = this._getState(pane);
    const btn = pane.querySelector('[data-media-more]');
    const empty = pane.querySelector('[data-media-empty]');
    const hasMore = st.loaded && st.page < st.pages;
    if (btn) {
      btn.hidden = !hasMore;
      if (!hasMore) {
        btn.disabled = false;
        btn.classList.remove('is-loading');
      }
    }
    if (empty) {
      empty.hidden = st.total > 0;
    }
  }
};

// ============================================================
// 文章卡片：点击空白处通过 PJAX 加载进入文章
// ============================================================
const ArticleCardManager = {
  _eventsBound: false,
  ghost: null,

  init() {
    if (this._eventsBound) return;
    this._eventsBound = true;
    Utils.on(document, 'click', (e) => {
      if (!e.target || !e.target.closest) return;
      // 交互元素（链接/按钮/图库）不拦截，保持原有行为
      if (e.target.closest('a, button')) return;
      const card = e.target.closest('.card[data-href], .rc-item[data-href]');
      if (!card) return;
      // 修饰键或非左键点击不处理
      if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      // 拖拽选择文本时不触发跳转
      const selection = window.getSelection ? window.getSelection().toString() : '';
      if (selection && selection.trim()) return;
      const href = card.getAttribute('data-href');
      if (!href || href === '#') return;
      e.preventDefault();
      this._navigate(href);
    });
  },

  _navigate(href) {
    if (window.xproSwup) {
      if (!this.ghost || !document.body.contains(this.ghost)) {
        this.ghost = Utils.create('a', {
          id: '__pjax_card_trigger',
          href: '/',
          'aria-hidden': 'true',
          tabindex: '-1',
          style: 'display:none;'
        });
        document.body.appendChild(this.ghost);
      }
      this.ghost.href = href;
      this.ghost.click();
    } else {
      window.location.href = href;
    }
  }
};

// ============================================================
// 卡片跳转：B站/GitHub 卡片（div 结构，无原生链接语义）
// ============================================================
const CardLinkManager = {
  _eventsBound: false,
  init() {
    if (this._eventsBound) return;
    this._eventsBound = true;
    Utils.on(document, 'click', (e) => {
      if (!e.target || !e.target.closest) return;
      const card = e.target.closest('.bili-card[data-href], .github-card[data-href]');
      if (!card) return;
      if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      const href = card.getAttribute('data-href');
      if (!href || href === '#') return;
      e.preventDefault();
      window.open(href, '_blank', 'noopener');
    });
    Utils.on(document, 'keydown', (e) => {
      if (e.key !== 'Enter') return;
      const card = e.target.closest('.bili-card[data-href], .github-card[data-href]');
      if (!card) return;
      const href = card.getAttribute('data-href');
      if (!href || href === '#') return;
      e.preventDefault();
      window.open(href, '_blank', 'noopener');
    });
  }
};

// ============================================================
// 视频卡片管理器（H5 Video.js 10 / iframe 自动识别，按需加载）
// ============================================================
const VideoCardManager = {
  _videojsPromise: null,
  _hlsPromise: null,
  _observer: null,

  /**
   * 解析 Video.js 资源目录：优先后台配置（本地 / CDN），否则回退到主题本地目录
   */
  _base() {
    let base = window.VIDEOJS_BASE || '';
    if (!base) {
      const script = document.querySelector('script[src*="assets/js/script.js"]');
      base = script ? new URL('./videojs/', script.src).href : 'assets/js/videojs/';
    }
    return base.endsWith('/') ? base : base + '/';
  },

  /**
   * 生成外链视频代理地址（处理防盗链 Referer 校验的直链）
   */
  _buildProxyUrl(src) {
    let api = window.VIDEO_PROXY_API || '';
    if (!api) {
      const base = this._base();
      const match = base.match(/^https?:\/\/.+\/(assets\/js\/videojs\/)$/);
      if (match) {
        api = base.slice(0, -match[1].length) + 'libs/VideoProxy.php';
      }
    }
    if (!api) return '';
    return api + (api.indexOf('?') === -1 ? '?' : '&') + 'url=' + encodeURIComponent(src);
  },

  /**
   * 已知存在防盗链校验的直链域名，直接走代理
   */
  _needsProxy(src) {
    try {
      const host = new URL(src, window.location.href).hostname.toLowerCase();
      return /(^|\.)(?:ixigua|ixiguavideo|douyin|douyinvod|zijieapi)\.com$/.test(host);
    } catch (e) {
      return false;
    }
  },

  /**
   * 加载单个 Video.js 模块
   */
  _loadModule(path) {
    const base = this._base();
    return new Promise((resolve, reject) => {
      const script = document.createElement('script');
      script.type = 'module';
      script.src = base + path;
      script.onload = () => resolve();
      script.onerror = () => {
        script.remove();
        reject(new Error('模块加载失败：' + script.src));
      };
      document.head.appendChild(script);
    });
  },

  /**
   * 按需加载 Video.js 10（H5 视频卡片进入视口前 600px 时才调用，异步加载不阻塞首屏）
   */
  _loadVideoJs() {
    if (!this._videojsPromise) {
      this._videojsPromise = this._loadModule('locales/zh-CN.js')
        .then(() => this._loadModule('video.js'))
        .catch((err) => {
          this._videojsPromise = null;
          throw err;
        });
    }
    return this._videojsPromise;
  },

  /**
   * 按需加载 HLS 媒体元素（m3u8 使用 hls.js 引擎，兼容 TS 分片；SPF 轻量引擎不支持 TS 音频格式）
   */
  _loadHls() {
    if (!this._hlsPromise) {
      this._hlsPromise = this._loadModule('media/hlsjs-video.js').catch((err) => {
        this._hlsPromise = null;
        throw err;
      });
    }
    return this._hlsPromise;
  },

  init() {
    if (this._observer) {
      this._observer.disconnect();
      this._observer = null;
    }
    // 点击外链播放器内区域时焦点会进入 iframe（window 失焦，activeElement 变为 iframe），借此互斥暂停其它卡片
    if (!this._frameFocusBound) {
      this._frameFocusBound = true;
      Utils.on(window, 'blur', () => {
        const active = document.activeElement;
        if (!active || !active.classList || !active.classList.contains('video-card-frame-el')) return;
        const card = active.closest('.video-card[data-video-card]');
        if (!card) return;
        card.dataset.videoInteracted = '1';
        this._pauseOtherCards(card);
      });
    }
    const cards = Utils.$$('.video-card[data-video-card]');
    if (!cards.length) return;

    const activate = (card) => {
      if (!card.isConnected || card.dataset.videoInit === '1') return;
      card.dataset.videoInit = '1';
      if (card.querySelector('video-skin')) {
        let ready = this._loadVideoJs();
        if (card.querySelector('hlsjs-video')) {
          ready = ready.then(() => this._loadHls());
        }
        ready
          .then(() => {
            this._setupH5Card(card);
          })
          .catch((err) => {
            delete card.dataset.videoInit;
            console.error('[VideoCard] H5 播放器初始化失败:', err);
          });
      } else if (card.querySelector('.video-card-frame-el')) {
        this._setupFrameCard(card);
        card.dataset.videoReady = '1';
      }
    };

    if (!('IntersectionObserver' in window)) {
      cards.forEach(activate);
      return;
    }

    // 进入视口前 600px 即初始化：视频 / iframe / 封面按需加载，同时留出加载提前量
    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        observer.unobserve(entry.target);
        activate(entry.target);
      });
    }, { rootMargin: '600px 0px', threshold: 0 });
    this._observer = observer;

    cards.forEach((card) => {
      if (card.dataset.videoInit !== '1') {
        observer.observe(card);
      }
    });
  },

  _setActive(list, active) {
    list.forEach((btn) => {
      const on = btn === active;
      btn.classList.toggle('is-active', on);
      const role = btn.getAttribute('role');
      if (role === 'tab') {
        btn.setAttribute('aria-selected', on ? 'true' : 'false');
      } else if (btn.hasAttribute('aria-pressed')) {
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
      }
    });
  },

  /**
   * 暂停除当前卡片外的所有视频卡片（同一页面只允许一个视频播放）
   */
  _pauseOtherCards(currentCard) {
    Utils.$$('.video-card[data-video-card]').forEach((card) => {
      if (!card || card === currentCard) return;
      const video = card.querySelector('.video-card-el');
      if (video && !video.paused) {
        try {
          video.pause();
        } catch (err) {
          // 忽略媒体元素未就绪时的暂停异常
        }
      }
      const iframe = card.querySelector('.video-card-frame-el');
      if (iframe) this._pauseFrame(card, iframe);
    });
    // 同时暂停 Live Photo（Apple / Motion Photo），保持同一页面仅一个媒体播放
    if (typeof LivePhotoManager !== 'undefined' && typeof LivePhotoManager.pauseAll === 'function') {
      LivePhotoManager.pauseAll(currentCard);
    }
  },

  /**
   * 暂停平台外链播放器：YouTube 走 postMessage；哔哩哔哩跨域无法发送暂停指令，交互过后重置外链以停止播放
   */
  _pauseFrame(card, iframe) {
    const src = iframe.getAttribute('src') || '';
    if (!src) return;
    if (/youtube(?:-nocookie)?\.com\/embed\//i.test(src)) {
      try {
        const win = iframe.contentWindow;
        if (win) {
          win.postMessage(
            JSON.stringify({ event: 'command', func: 'pauseVideo', args: [] }),
            'https://www.youtube-nocookie.com'
          );
        }
      } catch (err) {
        // 忽略跨域通信异常
      }
      return;
    }
    if (card.dataset.videoInteracted === '1' && /^https?:\/\/player\.bilibili\.com\//i.test(src)) {
      delete card.dataset.videoInteracted;
      try {
        // 重新设置相同地址刷新外链播放器，使其停止播放并回到初始状态
        iframe.setAttribute('src', src);
      } catch (err) {
        // 忽略
      }
    }
  },

  /**
   * H5 视频卡片：竖屏识别 + 多集 / 线路切换（切换后保持暂停，不自动播放）
   */
  _setupH5Card(card) {
    const video = card.querySelector('.video-card-el');
    const stage = card.querySelector('.video-card-stage');
    const player = card.querySelector('video-player');
    const iframe = card.querySelector('.video-card-frame-el');
    const frameStage = iframe ? iframe.closest('.video-card-stage') : null;
    const nameEl = card.querySelector('.video-card-name');
    const badge = card.querySelector('.video-card-badge');
    const episodes = Utils.$$('.video-card-episode', card);
    const routes = Utils.$$('.video-card-route', card);
    if (!video || !stage || !player) return;

    let currentEpisode = card.querySelector('.video-card-episode.is-active') || episodes[0] || null;
    let currentRoute = card.querySelector('.video-card-route.is-active') || routes[0] || null;
    let loadedSrc = '';
    let currentSourceKey = '';
    let proxyAttempted = false;
    let readyTimer = null;

    // 确定方向与比例后才展示播放器，避免竖屏视频先以 16:9 无圆角贴边状态闪现
    const markReady = () => {
      if (card.dataset.videoReady === '1') return;
      clearTimeout(readyTimer);
      card.dataset.videoReady = '1';
    };
    const applyRatio = (ratio) => {
      if (!ratio || !isFinite(ratio) || ratio <= 0) return;
      stage.style.setProperty('--video-ratio', Number(ratio).toFixed(4));
      stage.classList.toggle('is-portrait', ratio < 1);
    };
    const syncOrientation = () => {
      if (video.videoWidth > 0 && video.videoHeight > 0) {
        applyRatio(video.videoWidth / video.videoHeight);
        markReady();
      }
    };
    video.addEventListener('loadedmetadata', syncOrientation);
    readyTimer = setTimeout(markReady, 2500);
    if (video.readyState >= 1) syncOrientation();

    const getSrc = (route, episode) => {
      if (!episode) return video.getAttribute('data-src') || '';
      if (!route) return episode.getAttribute('data-src') || '';
      const key = route.getAttribute('data-route') || '';
      return episode.getAttribute('data-src-' + key) || episode.getAttribute('data-src') || '';
    };

    const getPoster = (route, episode) => {
      const fallback = player.getAttribute('data-poster') || '';
      if (!episode) return fallback;
      if (!route) return episode.getAttribute('data-poster') || fallback;
      const key = route.getAttribute('data-route') || '';
      return episode.getAttribute('data-poster-' + key) || episode.getAttribute('data-poster') || fallback;
    };

    const syncRouteAvailability = () => {
      routes.forEach((route) => {
        route.disabled = !getSrc(route, currentEpisode);
      });
    };

    // 封面与视频首帧二选一：显示封面时隐藏视频画面，开始播放/拖动进度后恢复视频
    const applyPoster = (poster) => {
      if (poster) {
        player.setAttribute('poster', poster);
        card.classList.add('is-poster-visible');
      } else {
        player.removeAttribute('poster');
        card.classList.remove('is-poster-visible');
      }
    };

    const revealVideo = () => {
      card.classList.remove('is-poster-visible');
    };
    const handlePlay = () => {
      revealVideo();
      this._pauseOtherCards(card);
    };
    video.addEventListener('play', handlePlay);
    video.addEventListener('seeking', revealVideo);

    // 调节音量时显示数值提示（百分比）
    const volumeTip = document.createElement('div');
    volumeTip.className = 'video-card-volume-tip';
    volumeTip.setAttribute('aria-hidden', 'true');
    stage.appendChild(volumeTip);
    let volumeTimer = null;
    let lastVolume = video.muted ? 0 : video.volume;
    video.addEventListener('volumechange', () => {
      const currentVolume = video.muted ? 0 : video.volume;
      if (Math.abs(currentVolume - lastVolume) < 0.001) return;
      lastVolume = currentVolume;
      volumeTip.textContent = Math.round(currentVolume * 100) + '%';
      volumeTip.classList.add('is-visible');
      clearTimeout(volumeTimer);
      volumeTimer = setTimeout(() => volumeTip.classList.remove('is-visible'), 1200);
    });

    const loadVideoSrc = (url) => {
      loadedSrc = url;
      video.src = url;
      if (typeof video.load === 'function') video.load();
    };

    const applySource = (keepTime) => {
      const src = getSrc(currentRoute, currentEpisode);
      if (!src) return;

      // 混合合集：平台链接走 iframe 舞台，本地 / 直链走 H5 舞台
      if (iframe) {
        const info = this._parseVideoLink(src);
        if (info) {
          if (badge) badge.textContent = info.name;
          stage.hidden = true;
          if (frameStage) frameStage.hidden = false;
          if (!video.paused) {
            try { video.pause(); } catch (e) { /* 忽略 */ }
          }
          const label = currentEpisode ? ' · ' + currentEpisode.textContent.trim() : '';
          iframe.setAttribute('title', (nameEl ? nameEl.textContent : info.name) + label);
          if (iframe.getAttribute('src') !== info.url) {
            iframe.setAttribute('src', info.url);
          }
          markReady();
          return;
        }
        if (badge) badge.textContent = '视频';
        if (frameStage) frameStage.hidden = true;
        stage.hidden = false;
        if (iframe.getAttribute('src')) {
          iframe.removeAttribute('src');
        }
      }

      const poster = getPoster(currentRoute, currentEpisode);
      const prevTime = keepTime ? (video.currentTime || 0) : 0;

      applyPoster(poster);
      stage.classList.remove('is-portrait');

      if (currentSourceKey !== src) {
        currentSourceKey = src;
        proxyAttempted = false;
        let targetSrc = src;
        if (video.tagName === 'VIDEO' && this._needsProxy(src)) {
          const proxy = this._buildProxyUrl(src);
          if (proxy) {
            targetSrc = proxy;
            proxyAttempted = true;
          }
        }
        loadVideoSrc(targetSrc);
      }
      if (prevTime > 0) {
        const restore = () => {
          video.removeEventListener('loadedmetadata', restore);
          if (isFinite(video.duration) && prevTime < video.duration) {
            video.currentTime = prevTime;
          }
        };
        video.addEventListener('loadedmetadata', restore);
      }
    };

    // 直链防盗链等导致播放失败时，自动改用服务端代理重试一次
    const handleMediaError = () => {
      if (!proxyAttempted && video.tagName === 'VIDEO' && loadedSrc) {
        const proxy = this._buildProxyUrl(loadedSrc);
        if (proxy) {
          proxyAttempted = true;
          loadVideoSrc(proxy);
          return;
        }
      }
      markReady();
    };
    video.addEventListener('error', handleMediaError);

    const selectEpisode = (episode) => {
      currentEpisode = episode;
      this._setActive(episodes, episode);
      if (currentRoute && !getSrc(currentRoute, episode)) {
        const available = routes.find((route) => Boolean(getSrc(route, episode)));
        if (available) currentRoute = available;
      }
      syncRouteAvailability();
      this._setActive(routes, currentRoute);
      applySource(false);
    };

    const selectRoute = (route) => {
      currentRoute = route;
      this._setActive(routes, route);
      applySource(true);
    };

    episodes.forEach((btn) => {
      btn.addEventListener('click', () => {
        if (btn !== currentEpisode) selectEpisode(btn);
      });
    });
    routes.forEach((btn) => {
      btn.addEventListener('click', () => {
        if (!btn.disabled && btn !== currentRoute) selectRoute(btn);
      });
    });

    syncRouteAvailability();
    this._setActive(routes, currentRoute);
    this._setActive(episodes, currentEpisode);
    applySource(false);

    // 有封面时可先用封面比例确定方向，封面加载完立刻展示，无需等视频元数据（放在 applySource 之后避免被重置）
    const initialPoster = getPoster(currentRoute, currentEpisode);
    if (initialPoster) {
      const preloader = new Image();
      preloader.onload = () => {
        if (video.videoWidth > 0 && video.videoHeight > 0) return;
        if (preloader.naturalWidth > 0 && preloader.naturalHeight > 0) {
          applyRatio(preloader.naturalWidth / preloader.naturalHeight);
          markReady();
        }
      };
      preloader.src = initialPoster;
    }
  },

  /**
   * 生成哔哩哔哩外链播放器地址：关闭自动播放、不默认静音
   */
  _buildBilibiliUrl(bvid, aid, page) {
    const query = [];
    if (bvid) {
      query.push('bvid=' + encodeURIComponent(bvid));
    } else if (aid) {
      query.push('aid=' + encodeURIComponent(aid));
    } else {
      return '';
    }
    query.push('page=' + encodeURIComponent(page || '1'));
    query.push('autoplay=0');
    query.push('high_quality=1');
    query.push('muted=0');
    return 'https://player.bilibili.com/player.html?' + query.join('&');
  },

  /**
   * 自动识别哔哩哔哩（bvid / aid）与 YouTube 链接，统一输出不自动播放的嵌入地址
   */
  _parseVideoLink(raw) {
    const input = String(raw || '').trim();
    if (!input) return null;

    // 直接填写的 BV 号 / av 号
    const bvOnly = input.match(/^BV[0-9A-Za-z]{10}$/i);
    if (bvOnly) {
      return {
        provider: 'bilibili',
        name: '哔哩哔哩',
        url: this._buildBilibiliUrl(bvOnly[0].replace(/^bv/i, 'BV'), '', '1')
      };
    }
    const avOnly = input.match(/^av(\d+)$/i);
    if (avOnly) {
      return { provider: 'bilibili', name: '哔哩哔哩', url: this._buildBilibiliUrl('', avOnly[1], '1') };
    }

    let url;
    try {
      url = new URL(input, window.location.href);
    } catch (err) {
      return null;
    }
    const host = url.hostname.toLowerCase().replace(/^(?:www|m)\./, '');

    // 哔哩哔哩：播放器链接、普通视频页链接、bvid / aid
    if (host === 'bilibili.com' || host === 'player.bilibili.com') {
      let bvid = url.searchParams.get('bvid') || '';
      let aid = url.searchParams.get('aid') || '';
      if (!bvid) {
        const bvMatch = url.pathname.match(/BV[0-9A-Za-z]{10}/i);
        if (bvMatch) bvid = bvMatch[0].replace(/^bv/i, 'BV');
      }
      if (!bvid && !aid) {
        const avMatch = url.pathname.match(/\/av(\d+)/i);
        if (avMatch) aid = avMatch[1];
      }
      if (!bvid && !aid) {
        const bvLoose = input.match(/BV[0-9A-Za-z]{10}/i);
        if (bvLoose) bvid = bvLoose[0].replace(/^bv/i, 'BV');
        const avLoose = input.match(/[?&](?:aid|avid)=(\d+)/i);
        if (!bvid && avLoose) aid = avLoose[1];
      }
      if (bvid || aid) {
        const page = url.searchParams.get('page') || url.searchParams.get('p') || '1';
        return { provider: 'bilibili', name: '哔哩哔哩', url: this._buildBilibiliUrl(bvid, aid, page) };
      }
      return null;
    }

    // YouTube：watch / youtu.be / embed / shorts / live 链接
    if (host === 'youtu.be' || host === 'youtube.com' || host === 'youtube-nocookie.com') {
      let id = '';
      if (host === 'youtu.be') {
        id = url.pathname.split('/')[1] || '';
      } else if (url.searchParams.get('v')) {
        id = url.searchParams.get('v');
      } else {
        const ytMatch = url.pathname.match(/\/(?:embed|shorts|live|v)\/([\w-]{11})/);
        if (ytMatch) id = ytMatch[1];
      }
      if (/^[\w-]{11}$/.test(id)) {
        let embedUrl = 'https://www.youtube-nocookie.com/embed/' + id + '?autoplay=0&enablejsapi=1';
        if (/^https?:$/i.test(window.location.protocol)) {
          embedUrl += '&origin=' + encodeURIComponent(window.location.origin);
        }
        return { provider: 'youtube', name: 'YouTube', url: embedUrl };
      }
      return null;
    }

    return null;
  },

  /**
   * iframe 视频卡片：自动识别链接 + 多集 / 线路切换（不自动播放）
   */
  _setupFrameCard(card) {
    const iframe = card.querySelector('.video-card-frame-el');
    const badge = card.querySelector('.video-card-badge');
    const nameEl = card.querySelector('.video-card-name');
    const episodes = Utils.$$('.video-card-episode', card);
    const routes = Utils.$$('.video-card-route', card);
    if (!iframe) return;

    let currentEpisode = card.querySelector('.video-card-episode.is-active') || episodes[0] || null;
    let currentRoute = card.querySelector('.video-card-route.is-active') || routes[0] || null;

    const getUrl = (route, episode) => {
      if (!episode) return iframe.getAttribute('data-src') || '';
      if (!route) return episode.getAttribute('data-src') || '';
      const key = route.getAttribute('data-route') || '';
      return episode.getAttribute('data-src-' + key) || episode.getAttribute('data-src') || '';
    };

    const syncRouteAvailability = () => {
      routes.forEach((route) => {
        route.disabled = !getUrl(route, currentEpisode);
      });
    };

    const applySource = () => {
      const info = this._parseVideoLink(getUrl(currentRoute, currentEpisode));
      if (!info) return;
      card.setAttribute('data-provider', info.provider);
      if (badge) badge.textContent = info.name;
      const label = currentEpisode ? ' · ' + currentEpisode.textContent.trim() : '';
      iframe.setAttribute('title', (nameEl ? nameEl.textContent : info.name) + label);
      iframe.setAttribute('src', info.url);
    };

    const selectEpisode = (episode) => {
      currentEpisode = episode;
      this._setActive(episodes, episode);
      if (currentRoute && !getUrl(currentRoute, episode)) {
        const available = routes.find((route) => Boolean(getUrl(route, episode)));
        if (available) currentRoute = available;
      }
      syncRouteAvailability();
      this._setActive(routes, currentRoute);
      applySource();
    };

    const selectRoute = (route) => {
      currentRoute = route;
      this._setActive(routes, route);
      applySource();
    };

    episodes.forEach((btn) => {
      btn.addEventListener('click', () => {
        if (btn !== currentEpisode) selectEpisode(btn);
      });
    });
    routes.forEach((btn) => {
      btn.addEventListener('click', () => {
        if (!btn.disabled && btn !== currentRoute) selectRoute(btn);
      });
    });

    syncRouteAvailability();
    this._setActive(routes, currentRoute);
    this._setActive(episodes, currentEpisode);
    applySource();
  }
};

// ============================================================
// Live Photo 管理器（Apple Live PhotosKit / Android Motion Photo）
// ============================================================
const LivePhotoManager = {
  _lpkPromise: null,
  _motionObserver: null,
  _motionStates: [],
  _applePlayers: [],
  _appleAudios: [],
  _audioUnlockBound: false,
  _audioHintShown: false,
  _motionSrcCache: new Map(),

  /**
   * 读取后台配置的默认静音状态（未配置时默认静音）
   */
  _defaultMuted() {
    return window.LIVEPHOTO_MUTED !== false;
  },

  init() {
    this._clearMotionSrcCache();
    this._pruneDetached();
    this._bindAudioUnlock();
    const defaultMuted = this._defaultMuted();
    this._initApplePlayers(defaultMuted);
    this._initMotionPhotos(defaultMuted);
  },

  /**
   * 首次用户交互时解锁 Apple Live Photo 音频
   * 浏览器禁止在无任何交互的页面上播放有声媒体，点击 / 按键后悬停即可有声预览
   */
  _bindAudioUnlock() {
    if (this._audioUnlockBound) return;
    this._audioUnlockBound = true;
    const unlock = () => this._unlockAppleAudios();
    document.addEventListener('pointerdown', unlock, true);
    document.addEventListener('touchstart', unlock, true);
    document.addEventListener('keydown', unlock, true);
  },

  _unlockAppleAudios() {
    this._appleAudios.forEach((entry) => {
      if (entry.unlocked) return;
      const audio = entry.audio;
      if (!audio) return;
      entry.unlocked = true;
      try {
        audio.volume = 0;
        const promise = audio.play();
        const done = () => {
          try {
            audio.pause();
            audio.currentTime = 0;
          } catch (e) { /* 忽略 */ }
          audio.volume = 1;
          if (entry.el && entry.el.isPlaying) {
            try {
              const t = Number(entry.el.currentTime) || 0;
              if (isFinite(t) && Math.abs(audio.currentTime - t) > 0.15) {
                audio.currentTime = t;
              }
              const retry = audio.play();
              if (retry && typeof retry.catch === 'function') retry.catch(() => {});
            } catch (e) { /* 忽略 */ }
          }
        };
        if (promise && typeof promise.then === 'function') {
          promise.then(done).catch(() => {
            audio.volume = 1;
          });
        } else {
          done();
        }
      } catch (e) {
        try { audio.volume = 1; } catch (err) { /* 忽略 */ }
      }
    });
  },

  _showAudioBlockedHint() {
    if (this._audioHintShown) return;
    this._audioHintShown = true;
    if (typeof SnackbarManager !== 'undefined' && typeof SnackbarManager.show === 'function') {
      SnackbarManager.show('点击页面任意位置后，悬停即可有声播放 Live Photo', 'info', 3000);
    }
  },

  /**
   * 清理已随 Swup / 局部刷新移出 DOM 的旧实例与 Blob URL
   */
  _pruneDetached() {
    if (this._motionObserver) {
      this._motionObserver.disconnect();
      this._motionObserver = null;
    }
    this._motionStates = this._motionStates.filter((state) => {
      if (state.el.isConnected) return true;
      try { state.video.pause(); } catch (e) { /* 忽略 */ }
      if (state.blobUrl) {
        try { URL.revokeObjectURL(state.blobUrl); } catch (e) { /* 忽略 */ }
      }
      return false;
    });
    this._applePlayers = this._applePlayers.filter((el) => el.isConnected);
    this._appleAudios = this._appleAudios.filter((entry) => {
      if (entry.el && entry.el.isConnected) return true;
      const audio = entry.audio;
      try {
        audio.pause();
        audio.removeAttribute('src');
        if (typeof audio.load === 'function') audio.load();
      } catch (e) { /* 忽略 */ }
      return false;
    });
  },

  /**
   * 按需加载 LivePhotosKit（本地文件或官方 CDN，由后台「Live Photo 脚本来源」决定）
   */
  _loadLivePhotosKit() {
    if (window.LivePhotosKit) return Promise.resolve(window.LivePhotosKit);
    if (!this._lpkPromise) {
      this._lpkPromise = new Promise((resolve, reject) => {
        const src = window.LIVEPHOTOSKIT_SRC || '';
        if (!src) {
          reject(new Error('未配置 LivePhotosKit 脚本地址'));
          return;
        }
        const script = document.createElement('script');
        script.src = src;
        script.async = true;
        script.setAttribute('data-livephotoskit', '1');
        script.onload = () => {
          if (window.LivePhotosKit) {
            resolve(window.LivePhotosKit);
          } else {
            this._lpkPromise = null;
            script.remove();
            reject(new Error('LivePhotosKit 初始化失败'));
          }
        };
        script.onerror = () => {
          this._lpkPromise = null;
          script.remove();
          reject(new Error('LivePhotosKit 加载失败：' + src));
        };
        document.head.appendChild(script);
      });
    }
    return this._lpkPromise;
  },

  /**
   * Apple Live Photo：用 LivePhotosKit 增强所有 [data-live-photo] 元素
   */
  _initApplePlayers(defaultMuted) {
    const players = Utils.$$('.livephoto-player[data-live-photo]');
    if (!players.length) return;
    const setup = () => {
      players.forEach((el) => {
        if (!el.isConnected) return;
        if (!el.__isLPKPlayer__ && window.LivePhotosKit && typeof window.LivePhotosKit.augmentElementAsPlayer === 'function') {
          try {
            window.LivePhotosKit.augmentElementAsPlayer(el);
          } catch (err) {
            console.warn('[LivePhoto] Apple Live Photo 初始化失败:', err);
            return;
          }
        }
        if (!el.__isLPKPlayer__) return;
        el.classList.add('is-livephoto-ready');
        if (this._applePlayers.indexOf(el) === -1) {
          this._applePlayers.push(el);
        }
        this._bindApplePlayer(el, defaultMuted);
      });
    };
    if (window.LivePhotosKit) {
      setup();
      return;
    }
    this._loadLivePhotosKit().then(setup).catch((err) => {
      console.warn('[LivePhoto]', err);
    });
  },

  /**
   * Apple Live Photo：播放互斥，并在关闭默认静音时同步播放视频声音
   * （LivePhotosKit 内部渲染始终静音，这里通过独立 audio 元素补足声音）
   */
  _bindApplePlayer(el, defaultMuted) {
    if (el.dataset.livephotoBound === '1') return;
    el.dataset.livephotoBound = '1';
    let audio = null;
    if (!defaultMuted) {
      const videoSrc = el.getAttribute('data-video-src') || '';
      if (videoSrc) {
        audio = document.createElement('audio');
        audio.preload = 'auto';
        audio.src = videoSrc;
        this._appleAudios.push({ el, audio });
      }
    }
    if (typeof el.observe === 'function') {
      el.observe('isPlaying', (playing) => {
        if (playing) {
          this._pauseOthers(el);
          if (audio) {
            try {
              const t = Number(el.currentTime) || 0;
              if (isFinite(t) && Math.abs(audio.currentTime - t) > 0.15) {
                audio.currentTime = t;
              }
            } catch (e) { /* 忽略 */ }
            try {
              const promise = audio.play();
              if (promise && typeof promise.catch === 'function') {
                promise.catch((err) => {
                  if (err && err.name === 'NotAllowedError') {
                    this._showAudioBlockedHint();
                  }
                });
              }
            } catch (e) { /* 忽略 */ }
          }
        } else if (audio) {
          try {
            audio.pause();
            audio.currentTime = 0;
          } catch (e) { /* 忽略 */ }
        }
      });
    }
    // 桌面端悬停整个播放器即可预览（与 Motion Photo 保持一致）
    const hasHover = typeof window.matchMedia === 'function' && window.matchMedia('(hover: hover)').matches;
    if (hasHover) {
      Utils.on(el, 'mouseenter', () => {
        try {
          if (typeof el.play === 'function' && !el.isPlaying) {
            el.play();
          }
        } catch (e) { /* 忽略 */ }
      });
      Utils.on(el, 'mouseleave', () => {
        try {
          if (typeof el.pause === 'function') {
            el.pause();
          }
        } catch (e) { /* 忽略 */ }
      });
    }
  },

  /**
   * Android Motion Photo：绑定交互并按需提取内嵌 MP4 视频
   */
  _initMotionPhotos(defaultMuted) {
    const items = Utils.$$('.livephoto-motion[data-live-photo-motion]');
    if (!items.length) return;
    const states = [];
    items.forEach((el) => {
      let state = el.__livephotoMotion;
      if (!state) {
        state = this._setupMotion(el, defaultMuted);
      }
      if (!state) return;
      if (this._motionStates.indexOf(state) === -1) {
        this._motionStates.push(state);
      }
      states.push(state);
    });
    if (!states.length) return;

    if (!('IntersectionObserver' in window)) {
      states.forEach((state) => this._prepareMotion(state));
      return;
    }
    // 进入视口前 600px 再提取内嵌视频，避免首屏集中拉取
    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        observer.unobserve(entry.target);
        const state = entry.target.__livephotoMotion;
        if (state) this._prepareMotion(state);
      });
    }, { rootMargin: '600px 0px', threshold: 0 });
    this._motionObserver = observer;
    states.forEach((state) => {
      if (!state.ready && !state.failed) observer.observe(state.el);
    });
  },

  _setupMotion(el, defaultMuted) {
    const photo = el.querySelector('.livephoto-photo');
    const video = el.querySelector('.livephoto-video');
    const muteBtn = el.querySelector('.livephoto-mute');
    if (!photo || !video) return null;
    const src = el.getAttribute('data-src') || photo.getAttribute('src') || '';
    if (!src) return null;

    const state = {
      el,
      photo,
      video,
      muteBtn,
      badge: el.querySelector('.livephoto-badge'),
      src,
      muted: defaultMuted,
      ready: false,
      failed: false,
      fetching: false,
      playing: false,
      wantPlay: false,
      blobUrl: '',
      progressRaf: 0
    };
    el.__livephotoMotion = state;
    this._syncMotionMute(state);

    const hasHover = typeof window.matchMedia === 'function' && window.matchMedia('(hover: hover)').matches;

    const start = () => this._startMotion(state);
    const stop = () => {
      state.wantPlay = false;
      this._stopMotion(state);
    };

    if (hasHover) {
      Utils.on(el, 'mouseenter', () => {
        state.wantPlay = true;
        start();
      });
      Utils.on(el, 'mouseleave', stop);
    }
    if (muteBtn) {
      Utils.on(muteBtn, 'click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        state.muted = !state.muted;
        this._syncMotionMute(state);
      });
    }
    Utils.on(video, 'playing', () => {
      state.playing = true;
      el.classList.add('is-playing');
      this._startMotionProgress(state);
    });
    Utils.on(video, 'ended', stop);
    Utils.on(video, 'error', () => {
      if (!state.video.getAttribute('src')) return;
      state.failed = true;
      state.wantPlay = false;
      el.classList.add('is-failed');
      this._stopMotion(state);
    });
    return state;
  },

  _syncMotionMute(state) {
    state.video.muted = state.muted;
    if (!state.muteBtn) return;
    state.muteBtn.classList.toggle('is-muted', state.muted);
    state.muteBtn.setAttribute('aria-pressed', state.muted ? 'true' : 'false');
  },

  _startMotion(state) {
    if (state.failed) return;
    if (!state.ready) {
      this._prepareMotion(state);
      return;
    }
    this._pauseOthers(state.el);
    try { state.video.currentTime = 0; } catch (e) { /* 忽略 */ }
    state.video.muted = state.muted;
    const promise = state.video.play();
    if (promise && typeof promise.catch === 'function') {
      promise.catch(() => {
        // 浏览器限制有声自动播放时回退为静音播放
        if (!state.video.muted) {
          state.muted = true;
          this._syncMotionMute(state);
          const retry = state.video.play();
          if (retry && typeof retry.catch === 'function') retry.catch(() => {});
        }
      });
    }
  },

  _stopMotion(state) {
    state.playing = false;
    state.wantPlay = false;
    state.el.classList.remove('is-playing');
    this._stopMotionProgress(state);
    if (state.badge) state.badge.style.setProperty('--livephoto-progress', '0');
    try { state.video.pause(); } catch (e) { /* 忽略 */ }
    try { state.video.currentTime = 0; } catch (e) { /* 忽略 */ }
  },

  _startMotionProgress(state) {
    this._stopMotionProgress(state);
    const tick = () => {
      if (!state.playing) return;
      if (state.badge) {
        const duration = state.video.duration;
        const progress = duration > 0 && isFinite(duration) ? Math.max(0, Math.min(1, state.video.currentTime / duration)) : 0;
        state.badge.style.setProperty('--livephoto-progress', progress.toFixed(3));
      }
      state.progressRaf = requestAnimationFrame(tick);
    };
    tick();
  },

  _stopMotionProgress(state) {
    if (state.progressRaf) {
      cancelAnimationFrame(state.progressRaf);
      state.progressRaf = 0;
    }
  },

  _prepareMotion(state) {
    if (state.ready || state.fetching || state.failed) return;
    state.fetching = true;
    fetch(state.src)
      .then((response) => {
        if (!response.ok) throw new Error('HTTP ' + response.status);
        return response.arrayBuffer();
      })
      .then((buffer) => {
        state.fetching = false;
        if (!state.el.isConnected) return;
        const blob = this._extractMotionVideo(buffer);
        if (!blob) throw new Error('未找到内嵌 MP4 视频');
        state.blobUrl = URL.createObjectURL(blob);
        state.video.src = state.blobUrl;
        state.ready = true;
        try { state.video.load(); } catch (e) { /* 忽略 */ }
        if (state.wantPlay) this._startMotion(state);
      })
      .catch((err) => {
        state.fetching = false;
        state.failed = true;
        state.wantPlay = false;
        state.el.classList.add('is-failed');
        console.warn('[LivePhoto] 动态照片视频提取失败：', state.src, err);
      });
  },

  /**
   * 从 Motion Photo 图片字节中定位内嵌 MP4（ISO BMFF ftyp box）并截取为 Blob
   */
  _extractMotionVideo(buffer) {
    const bytes = new Uint8Array(buffer);
    const len = bytes.length;
    let firstFtyp = -1;
    let validStart = -1;
    for (let i = 0; i < len - 8; i++) {
      if (bytes[i + 4] === 0x66 && bytes[i + 5] === 0x74 && bytes[i + 6] === 0x79 && bytes[i + 7] === 0x70) {
        if (firstFtyp < 0) firstFtyp = i;
        const size = ((bytes[i] << 24) | (bytes[i + 1] << 16) | (bytes[i + 2] << 8) | bytes[i + 3]) >>> 0;
        if (size >= 12 && i + size <= len) {
          validStart = i;
          break;
        }
      }
    }
    const start = validStart >= 0 ? validStart : firstFtyp;
    if (start < 0) return null;
    return new Blob([bytes.subarray(start)], { type: 'video/mp4' });
  },

  /**
   * 为灯箱等场景按需解析 Motion Photo 的内嵌视频地址（复用已提取的 Blob 并缓存）
   */
  resolveMotionVideoSrc(src) {
    if (!src) return Promise.reject(new Error('缺少 Live Photo 图片地址'));
    for (const state of this._motionStates) {
      if (state.src === src && state.ready && state.blobUrl) {
        return Promise.resolve(state.blobUrl);
      }
    }
    const cached = this._motionSrcCache.get(src);
    if (cached) return cached.promise;
    const entry = { url: '', cancelled: false, promise: null };
    entry.promise = new Promise((resolve, reject) => {
      fetch(src)
        .then((response) => {
          if (!response.ok) throw new Error('HTTP ' + response.status);
          return response.arrayBuffer();
        })
        .then((buffer) => {
          if (entry.cancelled) throw new Error('已取消');
          const blob = this._extractMotionVideo(buffer);
          if (!blob) throw new Error('未找到内嵌 MP4 视频');
          entry.url = URL.createObjectURL(blob);
          resolve(entry.url);
        })
        .catch((err) => {
          this._motionSrcCache.delete(src);
          reject(err);
        });
    });
    this._motionSrcCache.set(src, entry);
    return entry.promise;
  },

  _clearMotionSrcCache() {
    if (!this._motionSrcCache) return;
    this._motionSrcCache.forEach((entry) => {
      entry.cancelled = true;
      if (entry.url) {
        try { URL.revokeObjectURL(entry.url); } catch (e) { /* 忽略 */ }
      }
    });
    this._motionSrcCache.clear();
  },

  /**
   * 暂停其它 Live Photo 与视频卡片（同一页面仅允许一个媒体播放）
   */
  _pauseOthers(currentEl) {
    this.pauseAll(currentEl);
    if (typeof VideoCardManager !== 'undefined' && typeof VideoCardManager._pauseOtherCards === 'function') {
      VideoCardManager._pauseOtherCards(currentEl);
    }
  },

  /**
   * 暂停页面上所有 Live Photo（可由视频卡片互斥逻辑调用）
   */
  pauseAll(excludeEl) {
    this._motionStates.forEach((state) => {
      const skip = excludeEl && (state.el === excludeEl || (state.el.contains && state.el.contains(excludeEl)) || (excludeEl.contains && excludeEl.contains(state.el)));
      if (skip) return;
      this._stopMotion(state);
    });
    this._applePlayers.forEach((el) => {
      const skip = excludeEl && (el === excludeEl || (el.contains && el.contains(excludeEl)) || (excludeEl.contains && excludeEl.contains(el)));
      if (skip) return;
      try {
        if (typeof el.pause === 'function') el.pause();
      } catch (e) { /* 忽略 */ }
    });
  }
};

// ============================================================
// Live Photo 灯箱（Fancybox 6 自定义幻灯片，Apple / Motion 统一播放）
// ============================================================
const LivePhotoLightbox = {
  _bound: false,
  _instance: null,
  _carousel: null,
  _syncHandler: null,
  _states: [],
  _activeState: null,
  _hlsVideo: null,

  _VOLUME_ON_ICON: '<svg class="icon icon-volume-on" aria-hidden="true" viewBox="0 0 24 24"><path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3c0-1.77-1.02-3.29-2.5-4.03v8.05c1.48-.73 2.5-2.25 2.5-4.02zM14 3.23v2.06c2.89.86 5 3.54 5 6.71s-2.11 5.85-5 6.71v2.06c4.01-.91 7-4.49 7-8.77s-2.99-7.86-7-8.77z"/></svg>',
  _VOLUME_OFF_ICON: '<svg class="icon icon-volume-off" aria-hidden="true" viewBox="0 0 24 24"><path d="M16.5 12c0-1.77-1.02-3.29-2.5-4.03v2.21l2.45 2.45c.03-.2.05-.41.05-.63zm2.5 0c0 .94-.2 1.82-.54 2.64l1.51 1.51C20.63 14.91 21 13.5 21 12c0-4.28-2.99-7.86-7-8.77v2.06c2.89.86 5 3.54 5 6.71zM4.27 3L3 4.27 7.73 9H3v6h4l5 5v-6.73l4.25 4.25c-.67.52-1.42.93-2.25 1.18v2.06c1.38-.31 2.63-.95 3.69-1.81L19.73 21 21 19.73l-9-9L4.27 3zM12 4L9.91 6.09 12 8.18V4z"/></svg>',
  _PLAY_ICON: '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M8 5.14v13.72c0 .79.87 1.27 1.54.85l10.3-6.86a1 1 0 0 0 0-1.7L9.54 4.29A1 1 0 0 0 8 5.14Z"/></svg>',
  _BADGE_HTML: '<span class="livephoto-badge-icon" aria-hidden="true"><svg viewBox="0 0 20 20" aria-hidden="true"><circle class="livephoto-badge-track" cx="10" cy="10" r="8.5"/><circle class="livephoto-badge-progress" cx="10" cy="10" r="8.5" pathLength="100" transform="rotate(-90 10 10)"/><path class="livephoto-badge-play" d="M8.1 6.3L14.1 10L8.1 13.7Z"/></svg></span><span class="livephoto-badge-text">LIVE</span>',

  init() {
    if (this._bound) return;
    this._bound = true;
    document.addEventListener('click', (e) => this._handleDocumentClick(e), true);
  },

  /**
   * 灯箱打开后是否以静音状态开始播放
   * 仅移动端（无悬停且粗指针）强制静音自动播放，桌面端保持后台「默认静音」设置
   */
  _shouldAutoplayMuted() {
    if (LivePhotoManager._defaultMuted()) return true;
    return typeof window.matchMedia === 'function'
      && window.matchMedia('(hover: none) and (pointer: coarse)').matches;
  },

  _handleDocumentClick(e) {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const hit = this._resolveClickTarget(e.target);
    if (!hit) return;
    e.preventDefault();
    e.stopPropagation();
    if (typeof e.stopImmediatePropagation === 'function') {
      e.stopImmediatePropagation();
    }
    this._open(hit);
  },

  _resolveClickTarget(target) {
    if (!(target instanceof Element)) return null;
    if (target.closest('.fancybox__container')) return null;
    if (target.closest('.livephoto-mute')) return null;
    if (target.closest('.author-media-bar')) return null;
    const authorItem = target.closest('.author-media-item');
    if (authorItem) {
      const grid = authorItem.closest('.author-media-grid');
      const link = authorItem.querySelector('a.author-media-thumb');
      if (!grid || !link) return null;
      if (authorItem.classList.contains('is-video')) {
        // m3u8（HLS）视频走自定义 hlsjs 播放幻灯片，其余视频仍由 Fancybox 默认处理
        return link.hasAttribute('data-hls') ? { authorMediaHls: link } : null;
      }
      return { authorMediaGrid: grid, node: authorItem };
    }
    const galleryLive = target.closest('.gallery-live');
    if (galleryLive) {
      const gallery = galleryLive.closest('.gallery');
      if (gallery) return { gallery, node: galleryLive };
      const liveEl = galleryLive.querySelector('.livephoto-player, .livephoto-motion');
      return liveEl ? { liveEl } : null;
    }
    const galleryLink = target.closest('a[data-fancybox]');
    if (galleryLink) {
      const gallery = galleryLink.closest('.gallery');
      if (gallery && gallery.querySelector('.gallery-live')) {
        return { gallery, node: galleryLink };
      }
      return null;
    }
    const liveEl = target.closest('.livephoto-player, .livephoto-motion');
    if (liveEl) return { liveEl };
    return null;
  },

  _getLiveInfo(el) {
    if (!el) return null;
    const img = el.querySelector('img');
    const caption = el.getAttribute('data-caption') || (img && img.alt) || 'Live Photo';
    if (el.matches('.livephoto-player[data-live-photo]')) {
      const photo = el.getAttribute('data-photo-src') || (img && img.getAttribute('src')) || '';
      const video = el.getAttribute('data-video-src') || '';
      if (!photo || !video) return null;
      return { type: 'apple', photo, video, caption };
    }
    if (el.matches('.livephoto-motion[data-live-photo-motion]')) {
      const photo = el.getAttribute('data-src') || (img && img.getAttribute('src')) || '';
      if (!photo) return null;
      return { type: 'motion', photo, caption };
    }
    return null;
  },

  _collectGallery(gallery, clickedNode) {
    const slides = [];
    let startIndex = 0;
    Array.from(gallery.children).forEach((child) => {
      if (child.classList.contains('gallery-live')) {
        const liveEl = child.querySelector('.livephoto-player, .livephoto-motion');
        const info = this._getLiveInfo(liveEl);
        if (!info) return;
        if (child === clickedNode || child.contains(clickedNode)) {
          startIndex = slides.length;
        }
        slides.push(this._buildLiveSlide(info));
        return;
      }
      if (child.matches('a[data-fancybox]')) {
        const img = child.querySelector('img');
        const href = child.getAttribute('href') || (img && img.getAttribute('src')) || '';
        if (!href) return;
        if (child === clickedNode || child.contains(clickedNode)) {
          startIndex = slides.length;
        }
        const caption = child.getAttribute('data-caption') || (img && img.alt) || '';
        slides.push({
          src: href,
          type: 'image',
          alt: caption,
          caption: caption,
          thumbSrc: (img && (img.currentSrc || img.getAttribute('src'))) || href,
          triggerEl: child
        });
      }
    });
    return { slides, startIndex };
  },

  /**
   * 收集作者页照片网格的灯箱幻灯片（普通图片 + 实况照片，复用实况播放能力）
   */
  _collectAuthorMediaGrid(grid, clickedNode) {
    const slides = [];
    let startIndex = 0;
    Array.from(grid.children).forEach((item) => {
      if (!item.classList || !item.classList.contains('author-media-item')) return;
      const link = item.querySelector('a.author-media-thumb');
      if (!link) return;
      const img = link.querySelector('img');
      const caption = link.getAttribute('data-caption') || (img && img.alt) || '';
      const isClicked = item === clickedNode || item.contains(clickedNode);
      const liveType = link.getAttribute('data-livephoto-type');
      if (liveType) {
        const photo = link.getAttribute('data-livephoto-photo') || link.getAttribute('href') || '';
        const video = link.getAttribute('data-livephoto-video') || '';
        if (!photo) return;
        if (liveType === 'apple' && !video) return;
        const info = liveType === 'apple'
          ? { type: 'apple', photo, video, caption }
          : { type: 'motion', photo, caption };
        if (isClicked) startIndex = slides.length;
        slides.push(this._buildLiveSlide(info));
        return;
      }
      const href = link.getAttribute('href') || (img && img.getAttribute('src')) || '';
      if (!href) return;
      if (isClicked) startIndex = slides.length;
      slides.push({
        src: href,
        type: link.getAttribute('data-type') || 'image',
        alt: caption,
        caption: caption,
        thumbSrc: (img && (img.currentSrc || img.getAttribute('src'))) || link.getAttribute('data-thumb') || href,
        triggerEl: link
      });
    });
    return { slides, startIndex };
  },

  _buildLiveSlide(info) {
    const root = document.createElement('div');
    root.className = 'livephoto-lightbox';
    root.setAttribute('role', 'group');
    root.setAttribute('aria-label', info.caption || 'Live Photo');

    const stage = document.createElement('div');
    stage.className = 'livephoto-lightbox-stage';

    const poster = document.createElement('img');
    poster.className = 'livephoto-lightbox-poster';
    poster.src = info.photo;
    poster.alt = info.caption || 'Live Photo';
    poster.draggable = false;

    const video = document.createElement('video');
    video.className = 'livephoto-lightbox-video';
    video.setAttribute('playsinline', '');
    video.setAttribute('webkit-playsinline', '');
    video.playsInline = true;
    video.loop = true;
    video.preload = 'metadata';
    video.poster = info.photo;

    const tools = document.createElement('span');
    tools.className = 'livephoto-tools';

    const badge = document.createElement('span');
    badge.className = 'livephoto-badge';
    badge.setAttribute('aria-hidden', 'true');
    badge.innerHTML = this._BADGE_HTML;

    const muteBtn = document.createElement('button');
    muteBtn.type = 'button';
    muteBtn.className = 'livephoto-mute';
    muteBtn.setAttribute('aria-label', '切换声音');
    muteBtn.title = '切换声音';
    muteBtn.innerHTML = this._VOLUME_ON_ICON + this._VOLUME_OFF_ICON;

    tools.appendChild(badge);
    tools.appendChild(muteBtn);

    const playBtn = document.createElement('button');
    playBtn.type = 'button';
    playBtn.className = 'livephoto-lightbox-play';
    playBtn.setAttribute('aria-label', '播放');
    playBtn.innerHTML = this._PLAY_ICON;

    const progress = document.createElement('div');
    progress.className = 'livephoto-lightbox-progress';
    const progressFill = document.createElement('span');
    progressFill.className = 'livephoto-lightbox-progress-fill';
    progress.appendChild(progressFill);

    const errorTip = document.createElement('span');
    errorTip.className = 'livephoto-lightbox-error';
    errorTip.textContent = '动态内容加载失败，已显示静态图片';

    stage.appendChild(poster);
    stage.appendChild(video);
    stage.appendChild(tools);
    stage.appendChild(playBtn);
    stage.appendChild(progress);
    stage.appendChild(errorTip);
    root.appendChild(stage);

    const state = {
      root,
      stage,
      poster,
      video,
      badge,
      muteBtn,
      playBtn,
      progress,
      progressFill,
      info,
      muted: this._shouldAutoplayMuted(),
      active: false,
      wantPlay: true,
      playing: false,
      failed: false,
      sourcePromise: null,
      raf: 0
    };
    root.__livePhotoLightbox = state;
    this._states.push(state);
    this._syncLightboxMute(state);

    muteBtn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      state.muted = !state.muted;
      this._syncLightboxMute(state);
    });
    playBtn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      this._toggleLightboxPlay(state);
    });
    stage.addEventListener('click', (e) => {
      if (e.target && e.target.closest && e.target.closest('.livephoto-tools, .livephoto-lightbox-progress')) return;
      e.preventDefault();
      e.stopPropagation();
      this._toggleLightboxPlay(state);
    });
    progress.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      const duration = state.video.duration;
      if (!(duration > 0) || !isFinite(duration)) return;
      const rect = progress.getBoundingClientRect();
      const ratio = Math.max(0, Math.min(1, (e.clientX - rect.left) / Math.max(1, rect.width)));
      try {
        state.video.currentTime = ratio * duration;
      } catch (err) { /* 忽略 */ }
    });
    video.addEventListener('playing', () => {
      state.playing = true;
      root.classList.add('is-playing', 'has-video');
      this._startLightboxProgress(state);
    });
    video.addEventListener('pause', () => {
      state.playing = false;
      root.classList.remove('is-playing');
      this._stopLightboxProgress(state);
    });
    video.addEventListener('canplay', () => root.classList.remove('is-buffering'));
    video.addEventListener('waiting', () => {
      if (state.active) root.classList.add('is-buffering');
    });
    video.addEventListener('error', () => {
      if (!state.video.getAttribute('src')) return;
      this._failLightboxState(state);
    });

    return {
      src: info.photo,
      type: 'livephoto',
      alt: info.caption || 'Live Photo',
      caption: info.caption || 'Live Photo',
      thumbSrc: info.photo,
      downloadSrc: info.photo,
      html: root
    };
  },

  /**
   * 构建 HLS（m3u8）视频灯箱幻灯片（复用 Video.js 10 hlsjs-video 播放能力）
   */
  _buildHlsSlide(link) {
    const href = link.getAttribute('href') || '';
    const img = link.querySelector('img');
    const caption = link.getAttribute('data-caption') || (img && img.alt) || '';
    const poster = link.getAttribute('data-poster') || '';
    const root = document.createElement('div');
    root.className = 'author-media-hls';
    const player = document.createElement('video-player');
    if (poster) player.setAttribute('poster', poster);
    const skin = document.createElement('video-skin');
    const video = document.createElement('hlsjs-video');
    video.className = 'author-media-hls-video';
    video.setAttribute('playsinline', '');
    video.setAttribute('preload', 'metadata');
    skin.appendChild(video);
    player.appendChild(skin);
    root.appendChild(player);
    this._hlsVideo = video;
    if (typeof VideoCardManager !== 'undefined') {
      VideoCardManager._loadVideoJs()
        .then(() => VideoCardManager._loadHls())
        .then(() => {
          if (!root.isConnected) return;
          video.src = href;
          if (typeof video.load === 'function') video.load();
          const startPlay = () => {
            if (!root.isConnected) return;
            const promise = video.play();
            if (promise && typeof promise.catch === 'function') {
              promise.catch(() => {
                video.muted = true;
                const retry = video.play();
                if (retry && typeof retry.catch === 'function') retry.catch(() => {});
              });
            }
          };
          if (video.readyState >= 1) {
            startPlay();
          } else {
            video.addEventListener('loadedmetadata', startPlay, { once: true });
          }
        })
        .catch(() => {});
    }
    return {
      src: href,
      type: 'hlsvideo',
      alt: caption,
      caption: caption,
      thumbSrc: (img && (img.currentSrc || img.getAttribute('src'))) || link.getAttribute('data-thumb') || '',
      downloadSrc: href,
      html: root
    };
  },

  _syncLightboxMute(state) {
    state.video.muted = state.muted;
    if (!state.muteBtn) return;
    state.muteBtn.classList.toggle('is-muted', state.muted);
    state.muteBtn.setAttribute('aria-pressed', state.muted ? 'true' : 'false');
  },

  _toggleLightboxPlay(state) {
    if (state.failed || !state.active) return;
    if (state.video.paused) {
      state.wantPlay = true;
      this._playLightboxState(state);
    } else {
      state.wantPlay = false;
      try { state.video.pause(); } catch (e) { /* 忽略 */ }
    }
  },

  _ensureLightboxSource(state) {
    if (state.sourcePromise) return state.sourcePromise;
    let promise;
    if (state.info.type === 'apple') {
      const src = state.info.video || '';
      if (!src) {
        return Promise.reject(new Error('缺少视频地址'));
      }
      state.video.src = src;
      try { state.video.load(); } catch (e) { /* 忽略 */ }
      promise = Promise.resolve();
    } else {
      promise = LivePhotoManager.resolveMotionVideoSrc(state.info.photo).then((url) => {
        state.video.src = url;
        try { state.video.load(); } catch (e) { /* 忽略 */ }
      });
    }
    state.sourcePromise = promise.catch((err) => {
      state.sourcePromise = null;
      throw err;
    });
    return state.sourcePromise;
  },

  _playLightboxState(state) {
    if (!state.active || state.failed) return;
    const start = () => {
      if (!state.active || state.failed || state.wantPlay === false) return;
      state.video.muted = state.muted;
      const promise = state.video.play();
      if (promise && typeof promise.catch === 'function') {
        promise.catch(() => {
          if (state.video.muted) return;
          state.muted = true;
          this._syncLightboxMute(state);
          const retry = state.video.play();
          if (retry && typeof retry.catch === 'function') retry.catch(() => {});
        });
      }
    };
    if (state.sourcePromise) {
      state.sourcePromise.then(start).catch(() => {});
      return;
    }
    this._ensureLightboxSource(state)
      .then(start)
      .catch((err) => this._failLightboxState(state, err));
  },

  _failLightboxState(state, err) {
    if (state.failed) return;
    state.failed = true;
    state.sourcePromise = null;
    state.wantPlay = false;
    state.root.classList.add('is-failed');
    this._stopLightboxProgress(state);
    try { state.video.pause(); } catch (e) { /* 忽略 */ }
    console.warn('[LivePhoto] 灯箱动态内容加载失败：', state.info && state.info.photo, err || '');
  },

  _activateState(state) {
    state.active = true;
    state.wantPlay = true;
    state.root.classList.add('is-active');
    if (state.failed) return;
    this._ensureLightboxSource(state)
      .then(() => {
        if (state.active && state.wantPlay) this._playLightboxState(state);
      })
      .catch((err) => this._failLightboxState(state, err));
  },

  _deactivateState(state) {
    state.active = false;
    state.wantPlay = false;
    state.playing = false;
    this._stopLightboxProgress(state);
    try {
      state.video.pause();
      state.video.currentTime = 0;
    } catch (e) { /* 忽略 */ }
    state.root.classList.remove('is-playing', 'has-video', 'is-buffering');
    if (state.badge) state.badge.style.setProperty('--livephoto-progress', '0');
    if (state.progressFill) state.progressFill.style.width = '0%';
  },

  _startLightboxProgress(state) {
    this._stopLightboxProgress(state);
    const tick = () => {
      if (!state.playing || !state.active) return;
      const duration = state.video.duration;
      const progress = duration > 0 && isFinite(duration) ? Math.max(0, Math.min(1, state.video.currentTime / duration)) : 0;
      state.badge.style.setProperty('--livephoto-progress', progress.toFixed(3));
      state.progressFill.style.width = (progress * 100).toFixed(2) + '%';
      state.raf = requestAnimationFrame(tick);
    };
    tick();
  },

  _stopLightboxProgress(state) {
    if (state.raf) {
      cancelAnimationFrame(state.raf);
      state.raf = 0;
    }
  },

  _open(hit) {
    if (typeof window.Fancybox === 'undefined' || typeof window.Fancybox.show !== 'function') return;
    this._cleanupInstance();
    let slides = [];
    let startIndex = 0;
    if (hit.authorMediaGrid) {
      const collected = this._collectAuthorMediaGrid(hit.authorMediaGrid, hit.node);
      slides = collected.slides;
      startIndex = collected.startIndex;
    } else if (hit.authorMediaHls) {
      slides = [this._buildHlsSlide(hit.authorMediaHls)];
      startIndex = 0;
    } else if (hit.gallery) {
      const collected = this._collectGallery(hit.gallery, hit.node);
      slides = collected.slides;
      startIndex = collected.startIndex;
    } else if (hit.liveEl) {
      const info = this._getLiveInfo(hit.liveEl);
      if (!info) return;
      slides = [this._buildLiveSlide(info)];
      startIndex = 0;
    }
    if (!slides.length) return;

    if (typeof LivePhotoManager !== 'undefined' && typeof LivePhotoManager.pauseAll === 'function') {
      LivePhotoManager.pauseAll();
    }

    const theme = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    const baseOptions = (typeof ThemeManager !== 'undefined' && typeof ThemeManager._fancyboxOptions === 'function')
      ? ThemeManager._fancyboxOptions(theme)
      : { theme, loop: true };
    const options = Object.assign({}, baseOptions, {
      startIndex: startIndex,
      on: {
        ready: (instance) => this._bindInstance(instance),
        close: () => this._handleClose(),
        destroy: () => this._handleClose()
      }
    });
    try {
      window.Fancybox.show(slides, options);
    } catch (err) {
      console.warn('[LivePhoto] 灯箱初始化失败:', err);
      this._cleanupInstance();
    }
  },

  _bindInstance(instance) {
    this._instance = instance;
    const carousel = instance && typeof instance.getCarousel === 'function' ? instance.getCarousel() : null;
    this._carousel = carousel;
    if (carousel && typeof carousel.on === 'function') {
      const handler = () => this._syncActiveSlide();
      this._syncHandler = handler;
      carousel.on('change', handler);
      carousel.on('settle', handler);
    }
    this._syncActiveSlide();
    if (typeof window.requestAnimationFrame === 'function') {
      window.requestAnimationFrame(() => this._syncActiveSlide());
    }
  },

  _syncActiveSlide() {
    const instance = this._instance || (window.Fancybox && typeof window.Fancybox.getInstance === 'function' ? window.Fancybox.getInstance() : null);
    if (!instance) return;
    const slide = typeof instance.getSlide === 'function' ? instance.getSlide() : null;
    let root = slide && slide.htmlEl ? slide.htmlEl : null;
    if (!root && slide && slide.el) {
      root = slide.el.querySelector('.livephoto-lightbox');
    }
    const state = root && root.__livePhotoLightbox ? root.__livePhotoLightbox : null;
    const container = typeof instance.getContainer === 'function' ? instance.getContainer() : null;
    if (container) {
      container.classList.toggle('has-livephoto-slide', Boolean(state));
    }
    if (state === this._activeState) return;
    if (this._activeState) {
      this._deactivateState(this._activeState);
    }
    this._activeState = state || null;
    if (state) {
      this._activateState(state);
    }
  },

  _cleanupInstance() {
    if (this._carousel && this._syncHandler) {
      try {
        this._carousel.off('change', this._syncHandler);
        this._carousel.off('settle', this._syncHandler);
      } catch (e) { /* 忽略 */ }
    }
    this._states.forEach((state) => this._deactivateState(state));
    this._states = [];
    this._activeState = null;
    if (this._hlsVideo) {
      try { this._hlsVideo.pause(); } catch (e) { /* 忽略 */ }
      this._hlsVideo = null;
    }
    this._carousel = null;
    this._syncHandler = null;
    this._instance = null;
    document.querySelectorAll('.fancybox__container.has-livephoto-slide').forEach((el) => {
      el.classList.remove('has-livephoto-slide');
    });
  },

  _handleClose() {
    this._cleanupInstance();
  }
};

// ============================================================
// 模块分组（适配 Swup PJAX）
// ============================================================
const AppModules = {
  // 全局常驻模块：仅页面首次加载执行，Swup 切换不重复初始化
  global: [
    ThemeManager,
    AppearanceManager,
    ScrollManager,
    MobileMenuManager,
    SidePanelManager,
    SearchManager,
    ProfileCardManager,
    AccordionManager,
    SnackbarManager,
    DownloadManager,
    ArticleCardManager,
    CardLinkManager
  ],
  // 内容区模块：每次 Swup 局部刷新后必须重新初始化
  content: [
    ArchiveSortManager,
    ArchivesNavManager,
    CarouselManager,
    LikeManager,
    CommentManager,
    CommentEmojiManager,
    TOCManager,
    PostTocManager,
    ExpiredNoticeManager,
    CollapseManager,
    TabsManager,
    GitHubCardManager,
    FancyboxManager,
    BiliCardManager,
    ProfileModalManager,
    NoticeManager,
    MusicPlayerManager,
    VideoCardManager,
    LivePhotoManager,
    LivePhotoLightbox,
    AuthorCommentsManager,
    AuthorMediaManager,
    CodeBlockManager
  ],
  // 执行一组管理器 init，捕获异常防止单个模块崩溃阻塞全部
  runGroup(list) {
    list.forEach(mod => {
      try {
        mod.init();
      } catch (err) {
        console.error(`[Swup Module Error] init:`, err);
      }
    });
  }
};

// ============================================================
// 28. 应用启动器
// ============================================================
const App = {
  start() {
    // 首屏一次性执行全部模块
    AppModules.runGroup(AppModules.global);
    AppModules.runGroup(AppModules.content);
  }
};

// ============================================================
// Swup 初始化入口
// ============================================================
function initSwup() {
  const swup = new Swup({
    containers: ['#main-content', '.side-panel'],
    animateHistoryBrowsing: true,
    animationSelector: false,
    // 排除带 data-fancybox / data-no-swup / target="_blank" 的链接，避免 PJAX 抢占导致直接跳转
    linkSelector: 'a[href]:not([data-fancybox]):not([data-no-swup]):not([target="_blank"])',
    plugins: [
      new SwupPreloadPlugin({ preloadInitialPage: false }),
      new SwupHeadPlugin(),
      new SwupScrollPlugin({ animateScroll: true })
    ]
  });
  window.xproSwup = swup;

  // ============== PJAX 进度条 ==============
  const bar = Utils.$('#loadingProgress');
  if (bar) {
    let progressTimer = null;
    let finishTimer = null;
    let safetyTimer = null;

    function startProgress() {
      clearTimeout(progressTimer);
      clearTimeout(finishTimer);
      clearTimeout(safetyTimer);
      bar.style.transition = 'none';
      bar.style.width = '0%';
      bar.style.opacity = '';
      bar.classList.remove('is-loading');
      void bar.offsetHeight;
      bar.classList.add('is-loading');
      requestAnimationFrame(() => {
        bar.style.transition = 'width 0.2s ease-out';
        bar.style.width = '60%';
      });
      progressTimer = setTimeout(() => {
        bar.style.transition = 'width 0.15s ease-out';
        bar.style.width = '85%';
        progressTimer = setTimeout(() => {
          bar.style.transition = 'width 2.5s linear';
          bar.style.width = '95%';
        }, 300);
      }, 400);
      safetyTimer = setTimeout(() => {
        finishProgressToFull().then(() => fadeOutProgress());
      }, 6000);
    }

    function finishProgressToFull() {
      return new Promise((resolve) => {
        if (!bar) { resolve(); return; }
        clearTimeout(progressTimer);
        clearTimeout(safetyTimer);
        bar.style.transition = 'width 0.15s ease-out';
        bar.style.width = '100%';
        const onEnd = (e) => {
          if (e && e.propertyName !== 'width') return;
          bar.removeEventListener('transitionend', onEnd);
          resolve();
        };
        bar.addEventListener('transitionend', onEnd);
        finishTimer = setTimeout(() => {
          bar.removeEventListener('transitionend', onEnd);
          resolve();
        }, 200);
      });
    }

    function fadeOutProgress() {
      if (!bar) return;
      clearTimeout(finishTimer);
      clearTimeout(safetyTimer);
      if (parseFloat(bar.style.width) < 99.5) {
        bar.style.transition = 'none';
        bar.style.width = '100%';
        void bar.offsetHeight;
      }
      finishTimer = setTimeout(() => {
        bar.classList.remove('is-loading');
        bar.style.transition = 'width 0.3s ease, opacity 0.3s ease';
        bar.style.width = '0%';
        const onEnd = () => {
          bar.removeEventListener('transitionend', onEnd);
          bar.style.transition = '';
          bar.style.width = '';
          bar.style.opacity = '';
        };
        bar.addEventListener('transitionend', onEnd);
        setTimeout(() => {
          bar.removeEventListener('transitionend', onEnd);
          bar.style.transition = '';
          bar.style.width = '';
          bar.style.opacity = '';
        }, 350);
      }, 250);
    }

    swup.hooks.on('visit:start', () => startProgress());
    swup.hooks.on('page:load', async () => { await finishProgressToFull(); });
    swup.hooks.on('page:view', () => fadeOutProgress());
    swup.hooks.on('visit:end', () => fadeOutProgress());
  }

  // ============== 密码保护文章：显示/隐藏密码切换（事件委托，PJAX 安全） ==============
  if (!window._xproPasswordToggleBound) {
    window._xproPasswordToggleBound = true;
    Utils.on(document, 'click', function (e) {
      var toggleBtn = e.target.closest('.post-password-toggle');
      if (!toggleBtn) { return; }
      var form = toggleBtn.closest('.post-password-form');
      if (!form) { return; }
      var pwdInput = form.querySelector('.post-password-input');
      if (!pwdInput) { return; }
      var eyeIcon = toggleBtn.querySelector('.icon-eye');
      var eyeOffIcon = toggleBtn.querySelector('.icon-eye-off');
      var isShow = toggleBtn.getAttribute('aria-pressed') === 'true';
      if (!isShow) {
        pwdInput.type = 'text';
        if (eyeIcon) { eyeIcon.classList.add('hidden'); }
        if (eyeOffIcon) { eyeOffIcon.classList.remove('hidden'); }
        toggleBtn.setAttribute('aria-label', '隐藏密码');
        toggleBtn.setAttribute('aria-pressed', 'true');
      } else {
        pwdInput.type = 'password';
        if (eyeIcon) { eyeIcon.classList.remove('hidden'); }
        if (eyeOffIcon) { eyeOffIcon.classList.add('hidden'); }
        toggleBtn.setAttribute('aria-label', '显示密码');
        toggleBtn.setAttribute('aria-pressed', 'false');
      }
    });
  }

  // ============== 404 页：搜索框回车（PJAX 搜索） ==============
  Utils.on(document, 'keydown', (e) => {
    if (e.key !== 'Enter') return;
    const input = e.target.closest('#search-404-input');
    if (!input) return;
    e.preventDefault();
    const term = input.value.trim();
    if (!term) return;
    SearchManager.doSearch(term);
  });

  // ============== 密码保护文章表单 PJAX 支持 ==============
  if (!window._xproPasswordFormBound) {
    window._xproPasswordFormBound = true;
    Utils.on(document, 'submit', function (e) {
      var form = e.target.closest('.post-password-form');
      if (!form) { return; }

      e.preventDefault();

      // 空密码校验
      var passwordInput = form.querySelector('.post-password-input');
      var password = passwordInput ? passwordInput.value.trim() : '';
      if (!password) {
        if (typeof SnackbarManager !== 'undefined') {
          SnackbarManager.show('请输入密码', 'warning');
        }
        return;
      }

      startProgress();

      var submitBtn = form.querySelector('.post-password-submit');
      if (submitBtn) {
        submitBtn.textContent = '验证中…';
        submitBtn.disabled = true;
      }

      var formData = new FormData(form);
      fetch(form.action, {
        method: 'POST',
        body: formData,
        credentials: 'same-origin',
        redirect: 'follow'
      })
        .then(function (response) { return response.text().then(function (html) { return { html: html, response: response }; }); })
        .then(function (result) {
          var html = result.html;
          var parser = new DOMParser();
          var newDoc = parser.parseFromString(html, 'text/html');
          var newMain = newDoc.querySelector('#main-content');

          // 响应中没有 #main-content（密码错误时 Typecho 抛出异常，返回错误页）
          if (!newMain) {
            if (typeof SnackbarManager !== 'undefined') {
              SnackbarManager.show('密码错误，请重试', 'danger');
            }
            if (submitBtn) {
              submitBtn.textContent = '验证密码';
              submitBtn.disabled = false;
            }
            fadeOutProgress();
            return;
          }

          // 密码错误兜底（响应中包含密码表单，说明验证未通过）
          if (newMain.querySelector('.post-password-form')) {
            if (typeof SnackbarManager !== 'undefined') {
              SnackbarManager.show('密码错误，请重试', 'danger');
            }
            if (submitBtn) {
              submitBtn.textContent = '验证密码';
              submitBtn.disabled = false;
            }
            fadeOutProgress();
            return;
          }

          return finishProgressToFull().then(function () {
            // 密码验证成功后清除 Swup 缓存，避免返回再进入时命中加密状态的旧页面缓存
            if (window.xproSwup && window.xproSwup.cache && window.xproSwup.cache.clear) {
              window.xproSwup.cache.clear();
            }
            var currentMain = Utils.$('#main-content');
            if (currentMain) {
              currentMain.innerHTML = newMain.innerHTML;
              var currentSide = Utils.$('.side-panel');
              var newSide = newDoc.querySelector('.side-panel');
              if (currentSide && newSide) {
                currentSide.innerHTML = newSide.innerHTML;
              }
              document.title = newDoc.title;
              AppModules.runGroup(AppModules.content);
              fadeOutProgress();
              window.scrollTo({ top: 0, behavior: Utils.prefersReducedMotion() ? 'auto' : 'smooth' });
            }
          });
        })
        .catch(function (err) {
          console.error('[Swup] Password form submission failed:', err);
          if (typeof SnackbarManager !== 'undefined') {
            SnackbarManager.show('验证失败，请稍后重试', 'danger');
          }
          if (submitBtn) {
            submitBtn.textContent = '验证密码';
            submitBtn.disabled = false;
          }
          fadeOutProgress();
        });
    });
  }

  // 页面切换前销毁所有 Fancybox 实例，防止多实例冲突
  swup.hooks.on('visit:start', () => {
    if (window.Fancybox) {
      if (window.Fancybox.getInstances) {
        window.Fancybox.getInstances().forEach(inst => inst.destroy());
      } else if (typeof window.Fancybox.getInstance === 'function') {
        let inst;
        while ((inst = window.Fancybox.getInstance())) {
          inst.destroy();
        }
      }
    }
    if (typeof LivePhotoLightbox !== 'undefined' && typeof LivePhotoLightbox._handleClose === 'function') {
      LivePhotoLightbox._handleClose();
    }
    if (typeof ExpiredNoticeManager !== 'undefined' && typeof ExpiredNoticeManager.reset === 'function') {
      ExpiredNoticeManager.reset();
    }
  });

  // 刷新侧边栏登出链接的令牌：侧边栏不随 PJAX 重渲染，旧令牌绑定的是旧页面 URL，
  // Typecho 校验 Referer 时首次点击会失效，这里按当前页面 URL 重新获取
  const logoutUrlCache = {};
  function refreshLogoutLinks() {
    if (Utils.$$('[data-xpro-logout]').length === 0) return;
    const pageUrl = window.location.origin + window.location.pathname + window.location.search;
    const apply = (url) => {
      const currentUrl = window.location.origin + window.location.pathname + window.location.search;
      if (currentUrl !== pageUrl) return;
      Utils.$$('[data-xpro-logout]').forEach((link) => {
        link.href = url;
      });
    };
    if (logoutUrlCache[pageUrl]) {
      apply(logoutUrlCache[pageUrl]);
      return;
    }
    const api = window.XPRO_LOGOUT_URL || '/?action=logoutUrl';
    const sep = api.indexOf('?') === -1 ? '?' : '&';
    fetch(api + sep + 'url=' + encodeURIComponent(pageUrl), { credentials: 'same-origin' })
      .then((res) => (res.ok ? res.json() : null))
      .then((json) => {
        if (!json || !json.url) return;
        logoutUrlCache[pageUrl] = json.url;
        apply(json.url);
      })
      .catch(() => {});
  }

  // 更新侧边栏菜单高亮（PJAX 后 sidebar 未重新渲染）
  function updateSidebarActiveState() {
    const normalizePath = (url) => {
      try {
        const path = new URL(url, window.location.origin).pathname.replace(/\/$/, '');
        return path || '/';
      } catch {
        return '';
      }
    };

    const currentPath = normalizePath(window.location.href);
    const isActiveUrl = (href) => {
      if (!href || href === '#' || href.toLowerCase().startsWith('javascript:')) {
        return false;
      }
      return normalizePath(href) === currentPath;
    };

    document.querySelectorAll('.nav-link').forEach((link) => {
      if (link.tagName === 'A') {
        link.classList.toggle('active', isActiveUrl(link.getAttribute('href')));
        return;
      }

      if (!link.hasAttribute('data-has-submenu')) {
        return;
      }

      let isActive = isActiveUrl(link.getAttribute('data-url'));
      const submenu = link.nextElementSibling;
      if (submenu) {
        submenu.querySelectorAll('a.nav-link').forEach((subLink) => {
          const subActive = isActiveUrl(subLink.getAttribute('href'));
          subLink.classList.toggle('active', subActive);
          if (subActive) {
            isActive = true;
          }
        });
      }
      link.classList.toggle('active', isActive);
    });
  }

  // ============== 评论锚点：等布局稳定后滚动到位并触发高亮 ==============
  // 文章较长时，图片懒加载会使页面高度持续变化，Swup 在 page:view 时
  // 立即按当前高度滚动锚点，导致只滚到一半。这里轮询目标元素位置，
  // 连续两次稳定（或超时 2s）后再滚动，并触发 commentHighlight 动画。
  function triggerCommentHighlight(el) {
    el.classList.remove('highlight');
    el.style.animation = 'none';
    void el.offsetWidth;
    el.classList.add('highlight');
    el.style.animation = 'commentHighlight 2s ease';
    setTimeout(function () {
      el.classList.remove('highlight');
      // 保持内联 none，避免 animation-name 回退触发 fadeInUp 重播
      el.style.animation = 'none';
    }, 2100);
  }

  function handleCommentHash() {
    const hash = window.location.hash;
    if (!hash || !/^#comment-/.test(hash)) return;
    const target = document.getElementById(hash.slice(1));
    if (!target) return;
    let attempts = 20;
    let lastTop = -1;
    let stableCount = 0;
    const check = function () {
      const absTop = target.getBoundingClientRect().top + window.pageYOffset;
      if (absTop === lastTop) {
        stableCount++;
      } else {
        stableCount = 0;
        lastTop = absTop;
      }
      if (stableCount >= 2 || attempts <= 0) {
        window.scrollTo({
          top: Math.max(0, absTop - 80),
          behavior: Utils.prefersReducedMotion() ? 'auto' : 'smooth'
        });
        triggerCommentHighlight(target);
        return;
      }
      attempts--;
      setTimeout(check, 100);
    };
    setTimeout(check, 150);
  }

  // 新 DOM 渲染完成，重载所有内容区模块
  swup.hooks.on('page:view', () => {
    AppModules.runGroup(AppModules.content);
    updateSidebarActiveState();
    refreshLogoutLinks();
    handleCommentHash();
    // 如有代码高亮可在此追加 Prism.highlightAll()
  });

  // 首次加载（非 PJAX 导航）时同样处理评论锚点
  handleCommentHash();

  return swup;
}

// ============================================================
// 全局入口执行
// ============================================================
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', () => {
    App.start();
    initSwup();
  });
} else {
  App.start();
  initSwup();
}