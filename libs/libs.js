/**
 * XPro 主题 - 短代码插入助手
 *
 * 根据 libs/ContentFilter.php 的短代码定义生成对应代码，
 * 以模态框形式在 Typecho 后台文章/页面编辑器中使用。
 *
 * 使用前提：页面存在 <textarea id="text">（Typecho 原生编辑器）。
 * 加载本脚本后会自动创建右下角浮动按钮与模态框。
 */
(function () {
  'use strict';

  if (window.XProShortcodeHelper) {
    return;
  }

  var STYLE_ID = 'xpro-sc-style';
  if (!document.getElementById(STYLE_ID)) {
    var style = document.createElement('style');
    style.id = STYLE_ID;
    style.textContent =
      '#xpro-sc-fab,#xpro-owo-fab{' +
      'display:inline-flex;align-items:center;' +
      'padding:6px 14px;margin:0 8px 8px 0;' +
      'border:1px solid #b9c6d2;border-radius:4px;background:#fff;' +
      'color:#467B96;font-size:13px;font-weight:600;line-height:1.6;cursor:pointer;' +
      'font-family:inherit;box-sizing:border-box;text-indent:0;text-transform:none;}' +
      '#xpro-sc-fab:hover,#xpro-owo-fab:hover{background:#e8f1f8;border-color:#467B96;}' +
      '#wmd-button-row #xpro-sc-fab,#wmd-button-row #xpro-owo-fab{' +
      'width:auto;height:auto;overflow:visible;' +
      'display:inline-flex;align-items:center;padding:3px 10px;margin:0 4px 0 0;' +
      'border:1px solid #b9c6d2;border-radius:4px;background:#fff;' +
      'color:#467B96;font-size:12px;font-weight:600;line-height:1.6;cursor:pointer;' +
      'font-family:inherit;box-sizing:border-box;text-indent:0;text-transform:none;}' +
      '#wmd-button-row #xpro-sc-fab:hover,#wmd-button-row #xpro-owo-fab:hover{background:#e8f1f8;border-color:#467B96;}' +
      '.xpro-sc-overlay{' +
      'position:fixed;inset:0;z-index:99991;display:none;align-items:center;justify-content:center;' +
      'background:rgba(15,23,42,.45);backdrop-filter:blur(3px);padding:20px;}' +
      '.xpro-sc-overlay.open{display:flex;}' +
      '.xpro-sc-modal{' +
      'width:min(720px,100%);max-height:88vh;display:flex;flex-direction:column;' +
      'background:#fff;border-radius:14px;box-shadow:0 24px 60px rgba(15,23,42,.28);' +
      'overflow:hidden;color:#1f2937;font-size:14px;}' +
      '.xpro-sc-head{display:flex;align-items:center;justify-content:space-between;' +
      'padding:14px 18px;border-bottom:1px solid #eef1f5;background:#fafbfc;}' +
      '.xpro-sc-head h3{margin:0;font-size:16px;font-weight:700;color:#1f2937;}' +
      '.xpro-sc-close{border:none;background:transparent;cursor:pointer;font-size:20px;' +
      'color:#8a94a6;line-height:1;padding:4px 8px;border-radius:6px;}' +
      '.xpro-sc-close:hover{background:#eef1f5;color:#1f2937;}' +
      '.xpro-sc-types{display:flex;flex-wrap:wrap;gap:6px;padding:12px 16px;' +
      'border-bottom:1px solid #eef1f5;background:#fff;}' +
      '.xpro-sc-type-btn{border:1px solid #d8dee8;background:#fff;color:#4b5563;' +
      'padding:5px 12px;border-radius:999px;cursor:pointer;font-size:13px;transition:all .18s;}' +
      '.xpro-sc-type-btn:hover{border-color:#1890ff;color:#1890ff;}' +
      '.xpro-sc-type-btn.active{background:#1890ff;border-color:#1890ff;color:#fff;font-weight:600;}' +
      '.xpro-sc-body{flex:1;overflow-y:auto;padding:16px 18px;}' +
      '.xpro-sc-field{margin-bottom:14px;}' +
      '.xpro-sc-field>label{display:block;margin-bottom:5px;font-size:13px;font-weight:600;color:#374151;}' +
      '.xpro-sc-field .xpro-sc-help{display:block;margin-top:4px;font-size:12px;color:#8a94a6;line-height:1.5;}' +
      '.xpro-sc-input{width:100%;box-sizing:border-box;padding:8px 11px;border:1px solid #d8dee8;height:36px;' +
      'border-radius:8px;font-size:13px;color:#1f2937;background:#fff;font-family:inherit;}' +
      '.xpro-sc-input:focus{outline:none;border-color:#1890ff;box-shadow:0 0 0 3px rgba(24,144,255,.14);}' +
      'textarea.xpro-sc-input{min-height:72px;line-height:1.6;resize:vertical;}' +
      'select.xpro-sc-input{padding-right:28px;}' +
      '.xpro-sc-check{display:inline-flex;align-items:center;gap:7px;cursor:pointer;font-size:13px;color:#374151;}' +
      '.xpro-sc-check input{width:16px;height:16px;accent-color:#1890ff;}' +
      '.xpro-sc-repeat-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;}' +
      '.xpro-sc-repeat-head>label{font-size:13px;font-weight:600;color:#374151;margin:0;}' +
      '.xpro-sc-add-btn{border:1px dashed #1890ff;color:#1890ff;background:#f4f8ff;' +
      'padding:4px 12px;border-radius:999px;cursor:pointer;font-size:12px;}' +
      '.xpro-sc-add-btn:hover{background:#e8f3ff;}' +
      '.xpro-sc-repeat-item{border:1px solid #eef1f5;border-radius:10px;padding:12px 14px;margin-bottom:10px;' +
      'background:#fafbfc;position:relative;}' +
      '.xpro-sc-repeat-item .xpro-sc-del{position:absolute;top:8px;right:8px;border:none;background:transparent;' +
      'color:#b0b8c4;cursor:pointer;font-size:16px;line-height:1;padding:2px 6px;border-radius:6px;}' +
      '.xpro-sc-repeat-item .xpro-sc-del:hover{background:#fee2e2;color:#ef4444;}' +
      '.xpro-sc-repeat-item .xpro-sc-field{margin-bottom:10px;}' +
      '.xpro-sc-repeat-item .xpro-sc-field:last-child{margin-bottom:0;}' +
      '.xpro-sc-repeat-item .xpro-sc-field>label{font-size:12.5px;}' +
      '.xpro-sc-preview{padding:12px 18px;border-top:1px solid #eef1f5;background:#fafbfc;}' +
      '.xpro-sc-preview label{display:block;font-size:12px;color:#8a94a6;margin-bottom:6px;}' +
      '.xpro-sc-preview textarea{width:100%;box-sizing:border-box;min-height:84px;' +
      'background:#0f172a;color:#dbeafe;border:none;border-radius:8px;padding:10px 12px;' +
      'font-family:Consolas,Menlo,monospace;font-size:12px;line-height:1.6;resize:vertical;}' +
      '.xpro-sc-foot{display:flex;justify-content:flex-end;gap:10px;padding:12px 18px;' +
      'border-top:1px solid #eef1f5;background:#fff;}' +
      '.xpro-sc-btn{padding:8px 20px;border-radius:8px;cursor:pointer;font-size:13px;font-weight:600;' +
      'border:1px solid #d8dee8;background:#fff;color:#4b5563;transition:all .18s;font-family:inherit;}' +
      '.xpro-sc-btn:hover{border-color:#1890ff;color:#1890ff;}' +
      '.xpro-sc-btn.primary{background:#1890ff;border-color:#1890ff;color:#fff;}' +
      '.xpro-sc-btn.primary:hover{background:#40a9ff;border-color:#40a9ff;}' +
      '.xpro-sc-empty{color:#8a94a6;font-size:13px;text-align:center;padding:10px 0;}' +
      '.xpro-owo-modal{width:min(560px,100%);}' +
      '.xpro-owo-hint{font-size:12px;color:#8a94a6;margin-bottom:10px;line-height:1.5;}' +
      '.xpro-owo-folders{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px;}' +
      '.xpro-owo-folder{border:1px solid #d8dee8;background:#fff;color:#4b5563;' +
      'padding:4px 12px;border-radius:999px;cursor:pointer;font-size:13px;transition:all .18s;font-family:inherit;}' +
      '.xpro-owo-folder:hover{border-color:#1890ff;color:#1890ff;}' +
      '.xpro-owo-folder.active{background:#1890ff;border-color:#1890ff;color:#fff;font-weight:600;}' +
      '.xpro-owo-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:8px;}' +
      '.xpro-owo-item{display:flex;align-items:center;justify-content:center;aspect-ratio:1;padding:6px;' +
      'background:#fafbfc;border:1px solid #eef1f5;border-radius:8px;cursor:pointer;' +
      'color:#374151;font-size:20px;line-height:1;font-family:inherit;' +
      'transition:background .15s,border-color .15s,transform .15s;}' +
      '.xpro-owo-item:hover{background:#f4f8ff;border-color:#1890ff;transform:translateY(-1px);}' +
      '.xpro-owo-item img{width:100%;height:100%;object-fit:contain;display:block;pointer-events:none;}' +
      '.xpro-owo-empty{grid-column:1/-1;padding:24px 0;text-align:center;color:#8a94a6;font-size:13px;}' +
      /* Markdown 扩展语法按钮行：独立一行换行显示在 #wmd-button-bar 下方，风格与原生 wmd-button 保持一致 */
      '#wmd-button-bar{flex-wrap:wrap;}' +
      '#wmd-button-bar .xpro-md-row{flex:0 0 100%;display:flex;align-items:center;' +
      'list-style:none;margin:4px 0 0;padding:0;height:26px;line-height:1;}' +
      '#wmd-button-bar .xpro-md-row li{display:inline-block;margin-right:4px;padding:3px;' +
      'cursor:pointer;vertical-align:middle;border-radius:2px;}' +
      '#wmd-button-bar .xpro-md-row li:hover{background-color:#E9E9E6;}' +
      '#wmd-button-bar .xpro-md-row li span{display:block;width:auto;height:20px;line-height:20px;' +
      'padding:0 4px;font-size:12px;color:#444;white-space:nowrap;background:none;user-select:none;}' +
      '#wmd-button-bar .xpro-md-row li:hover span{color:#000;}' +
      '#wmd-button-row.wmd-visualhide ~ .xpro-md-row{visibility:hidden;}' +
      /* 扩展语法输入弹窗（沿用原生 wmd-prompt-dialog 样式） */
      '.wmd-prompt-dialog.xpro-md-dialog{margin-top:0;margin-left:0;transform:translate(-50%,-50%);' +
      'max-height:90vh;overflow-y:auto;}' +
      '.wmd-prompt-dialog.xpro-md-dialog .xpro-md-field{margin-bottom:10px;}' +
      '.wmd-prompt-dialog.xpro-md-dialog .xpro-md-field label{' +
      'display:block;margin-bottom:4px;font-size:12px;font-weight:600;color:#444;}' +
      '.wmd-prompt-dialog.xpro-md-dialog .xpro-md-field input[type="text"],' +
      '.wmd-prompt-dialog.xpro-md-dialog .xpro-md-field select,' +
      '.wmd-prompt-dialog.xpro-md-dialog .xpro-md-field textarea{' +
      'width:100%;margin-bottom:0;box-sizing:border-box;}' +
      '.wmd-prompt-dialog.xpro-md-dialog .xpro-md-field textarea{' +
      'min-height:84px;line-height:1.6;resize:vertical;}';
    document.head.appendChild(style);
  }

  /* ==================== 短代码定义 ==================== */
  function flagAttrs(flag) {
    return flag ? ' ' + flag : '';
  }

  function buildAttrs(pairs) {
    return pairs
      .filter(function (p) {
        var v = p[1];
        return v !== undefined && v !== null && v !== '' && v !== false;
      })
      .map(function (p) {
        return p[0] + '="' + String(p[1]).replace(/["']/g, '') + '"';
      })
      .join(' ');
  }

  function contentValue(v, sel) {
    var c = (v.content || '').trim();
    return c !== '' ? c : (sel && sel.trim() !== '' ? sel.trim() : '内容');
  }

  function nextFootnoteLabel() {
    var ta = state.textarea;
    var max = 0;
    if (ta) {
      var re = /\[\^(\d+)\]/g;
      var m;
      while ((m = re.exec(ta.value)) !== null) {
        var n = parseInt(m[1], 10);
        if (n > max) {
          max = n;
        }
      }
    }
    return String(max + 1);
  }

  function footnoteLabel(raw) {
    var label = String(raw || '').trim().replace(/[\[\]\s]+/g, '');
    return label !== '' ? label : nextFootnoteLabel();
  }

  function footnoteContent(raw) {
    var content = String(raw || '').trim();
    if (content === '') {
      content = '脚注内容';
    }
    return content.replace(/\r?\n+/g, '<br>');
  }

  var SHORTCODES = {
    button: {
      label: '按钮',
      desc: '普通按钮（可带点击脚本）',
      fields: [
        { name: 'theme', label: '主题', type: 'select', def: 'primary',
          options: [['primary', '主色'], ['secondary', '次要'], ['ghost', '幽灵'], ['danger', '危险']] },
        { name: 'size', label: '尺寸', type: 'select',
          options: [['', '默认'], ['sm', '小'], ['lg', '大']] },
        { name: 'onclick', label: '点击脚本（可选）', type: 'text', ph: '如 alert(1)' },
        { name: 'content', label: '按钮文字', type: 'textarea', def: '点击这里' }
      ],
      build: function (v, sel) {
        var a = buildAttrs([['theme', v.theme], ['size', v.size], ['onclick', v.onclick]]);
        return '[button' + (a ? ' ' + a : '') + ']' + contentValue(v, sel) + '[/button]';
      }
    },
    abutton: {
      label: '外链按钮',
      desc: '按钮形式的链接',
      fields: [
        { name: 'url', label: '链接地址', type: 'text', def: 'https://' },
        { name: 'theme', label: '主题', type: 'select', def: 'primary',
          options: [['primary', '主色'], ['secondary', '次要'], ['ghost', '幽灵'], ['danger', '危险']] },
        { name: 'size', label: '尺寸', type: 'select',
          options: [['', '默认'], ['sm', '小'], ['lg', '大']] },
        { name: 'content', label: '按钮文字', type: 'textarea', def: '前往查看' }
      ],
      build: function (v, sel) {
        var a = buildAttrs([['url', v.url], ['theme', v.theme], ['size', v.size]]);
        return '[abutton' + (a ? ' ' + a : '') + ']' + contentValue(v, sel) + '[/abutton]';
      }
    },
    collapse: {
      label: '折叠框',
      desc: '可展开/收起的内容块',
      fields: [
        { name: 'title', label: '标题', type: 'text', def: '展开查看' },
        { name: 'open', label: '默认展开', type: 'checkbox', flag: true },
        { name: 'content', label: '内容', type: 'textarea', def: '折叠内容' }
      ],
      build: function (v, sel) {
        var a = buildAttrs([['title', v.title]]) + flagAttrs(v.open ? 'open' : '');
        return '[collapse' + (a ? ' ' + a : '') + ']' + contentValue(v, sel) + '[/collapse]';
      }
    },
    tabs: {
      label: '选项卡',
      desc: '多个标签页切换',
      repeat: {
        addText: '添加选项卡',
        fields: [
          { name: 'title', label: '标签名', type: 'text', def: '标签' },
          { name: 'active', label: '默认激活', type: 'checkbox', flag: true },
          { name: 'content', label: '内容', type: 'textarea', def: '选项卡内容' }
        ]
      },
      build: function (v, sel) {
        var items = (v.items || []).filter(function (it) { return it.title !== '' || it.content !== ''; });
        if (!items.length) {
          items = [{ title: '标签一', active: true, content: '内容一' }, { title: '标签二', active: false, content: '内容二' }];
        }
        var lines = items.map(function (it) {
          var a = buildAttrs([['title', it.title]]) + flagAttrs(it.active ? 'active' : '');
          return '[tab' + (a ? ' ' + a : '') + ']' + (it.content || '内容') + '[/tab]';
        });
        return '[tabs]\n' + lines.join('\n') + '\n[/tabs]';
      }
    },
    timeline: {
      label: '时间线',
      desc: '带日期的事件列表',
      repeat: {
        addText: '添加事件',
        fields: [
          { name: 'date', label: '日期', type: 'text', ph: '如 2026-01-01' },
          { name: 'title', label: '标题', type: 'text', def: '事件标题' },
          { name: 'content', label: '描述', type: 'textarea', def: '事件描述' }
        ]
      },
      build: function (v) {
        var items = (v.items || []).filter(function (it) { return it.title !== '' || it.content !== ''; });
        if (!items.length) {
          items = [{ date: '2026-01-01', title: '事件一', content: '描述一' }];
        }
        var lines = items.map(function (it) {
          var a = buildAttrs([['date', it.date], ['title', it.title]]);
          return '[event' + (a ? ' ' + a : '') + ']' + (it.content || '描述') + '[/event]';
        });
        return '[timeline]\n' + lines.join('\n') + '\n[/timeline]';
      }
    },
    alert: {
      label: '提示框',
      desc: '信息/成功/警告/危险提示',
      fields: [
        { name: 'type', label: '类型', type: 'select', def: 'info',
          options: [['info', '信息'], ['success', '成功'], ['warning', '警告'], ['danger', '危险']] },
        { name: 'title', label: '标题（可选）', type: 'text' },
        { name: 'content', label: '内容', type: 'textarea', def: '提示内容' }
      ],
      build: function (v, sel) {
        var a = buildAttrs([['type', v.type], ['title', v.title]]);
        return '[alert' + (a ? ' ' + a : '') + ']' + contentValue(v, sel) + '[/alert]';
      }
    },
    reply: {
      label: '回复可见',
      desc: '评论文章后可见的内容',
      fields: [
        { name: 'content', label: '隐藏内容', type: 'textarea', def: '评论后可见的内容',
          help: '读者发表评论（审核通过）后可见，支持 Markdown 与短代码' }
      ],
      build: function (v, sel) {
        return '[reply]' + contentValue(v, sel) + '[/reply]';
      }
    },
    progress: {
      label: '进度条',
      desc: '技能/进度展示',
      fields: [
        { name: 'label', label: '名称', type: 'text', def: '技能' },
        { name: 'value', label: '数值（0-100）', type: 'number', def: '80' },
        { name: 'color', label: '颜色', type: 'select',
          options: [['', '默认'], ['success', '绿色'], ['warning', '橙色'], ['danger', '红色']] }
      ],
      build: function (v) {
        var n = Math.max(0, Math.min(100, parseInt(v.value, 10) || 0));
        var a = buildAttrs([['label', v.label], ['value', String(n)], ['color', v.color]]);
        return '[progress' + (a ? ' ' + a : '') + ']';
      }
    },
    gallery: {
      label: '图片网格',
      desc: '多图网格/相册',
      fields: [
        { name: 'cols', label: '列数', type: 'select', def: '3',
          options: [['2', '2 列'], ['3', '3 列'], ['4', '4 列']] },
        { name: 'visible', label: '可见张数（可选，小于总数时折叠为相册）', type: 'number' },
        { name: 'ar', label: '宽高比（可选，如 16/9）', type: 'text' },
        { name: 'content', label: '图片地址（每行一个 URL）', type: 'textarea', def: 'https://example.com/1.jpg\nhttps://example.com/2.jpg',
          help: '生成时为 Markdown 图片语法，如 ![](https://example.com/1.jpg)' }
      ],
      build: function (v) {
        var a = buildAttrs([['cols', v.cols], ['visible', v.visible], ['ar', v.ar]]);
        var imgs = String(v.content || '').split(/\r?\n/).map(function (u) { return u.trim(); })
          .filter(Boolean)
          .map(function (u) { return '![](' + u.replace(/["'()]/g, '') + ')'; });
        if (!imgs.length) {
          imgs = ['![](https://example.com/1.jpg)'];
        }
        return '[gallery' + (a ? ' ' + a : '') + ']\n' + imgs.join('\n') + '\n[/gallery]';
      }
    },
    livephoto: {
      label: 'Live Photo',
      desc: 'Apple Live Photo 或 Android Motion Photo 动态照片',
      fields: [
        { name: 'type', label: '类型', type: 'select', def: 'apple',
          options: [['apple', 'Apple Live Photo（图片 + 视频）'], ['motion', 'Android Motion Photo（内嵌视频的单张图片）']] },
        { name: 'photo', label: '图片地址', type: 'text', def: 'https://example.com/photo.jpg' },
        { name: 'video', label: '视频地址', type: 'text', ph: 'https://example.com/photo.mov',
          showIf: function (v) { return v.type === 'apple'; } },
        { name: 'ratio', label: '宽高比（可选，如 4/3、9/16）', type: 'text', ph: '默认 4/3' }
      ],
      build: function (v) {
        var photo = String(v.photo || '').trim() || 'https://example.com/photo.jpg';
        var a = buildAttrs([['photo', photo], ['video', v.type === 'apple' ? String(v.video || '').trim() : ''], ['ratio', String(v.ratio || '').trim()]]);
        return '[livephoto' + (a ? ' ' + a : '') + ']';
      }
    },
    download: {
      label: '下载卡片',
      desc: '文件下载入口 + 提取码',
      fields: [
        { name: 'name', label: '文件名', type: 'text', def: '文件.zip' },
        { name: 'size', label: '大小（可选）', type: 'text', ph: '如 100MB' },
        { name: 'url', label: '下载地址', type: 'text', def: 'https://' },
        { name: 'code', label: '提取码（可选）', type: 'text' },
        { name: 'source', label: '来源（可选）', type: 'text', def: '网盘' }
      ],
      build: function (v) {
        var a = buildAttrs([['name', v.name], ['size', v.size], ['url', v.url], ['code', v.code], ['source', v.source]]);
        return '[download' + (a ? ' ' + a : '') + ']';
      }
    },
    github: {
      label: 'GitHub 卡片',
      desc: '仓库信息卡片',
      fields: [
        { name: 'repo', label: '仓库（owner/repo）', type: 'text', def: 'owner/repo' }
      ],
      build: function (v) {
        return '[github repo="' + (v.repo || 'owner/repo') + '"]';
      }
    },
    bilibili: {
      label: 'B站卡片',
      desc: '视频信息卡片',
      fields: [
        { name: 'bv', label: 'BV 号', type: 'text', ph: '如 BV1xx411c7mD' },
        { name: 'av', label: 'AV 号（与 BV 二选一）', type: 'text', ph: '如 170001' }
      ],
      build: function (v) {
        if (v.bv) {
          return '[bilibili bv="' + v.bv + '"]';
        }
        return '[bilibili av="' + (v.av || '') + '"]';
      }
    },
    video: {
      label: '视频卡片',
      desc: '支持单视频、多集视频和多线路视频；H5 支持 mp4 / webm / m3u8，B站 / YouTube 链接自动生成 iframe 卡片',
      fields: [
        { name: 'mode', label: '视频形式', type: 'select', def: 'single',
          options: [
            ['single', '单视频（单集单线路）'],
            ['episodes', '多集视频（单线路多集）'],
            ['routes', '多线路视频（可多线路多集）']
          ],
          help: '先选择视频形式，下方会显示对应的填写区域' },
        { name: 'title', label: '卡片标题', type: 'text', def: '视频标题' },
        { name: 'src', label: '视频地址', type: 'text', ph: 'mp4 / webm / m3u8 或 B站 / YouTube 链接',
          showIf: function (v) { return v.mode === 'single'; },
          help: '填写 B站 / YouTube 链接会自动生成 iframe 卡片' },
        { name: 'poster', label: '默认封面图（可选）', type: 'text', ph: '不填写则显示视频首帧',
          help: '设置了封面只显示封面；分集单独封面优先于默认封面' }
      ],
      repeats: [
        {
          name: 'episodes',
          addText: '分集列表（多集视频）',
          desc: '每条分集生成一个 [episode] 标签，地址留空的条目会被忽略',
          showIf: function (v) { return v.mode === 'episodes'; },
          fields: [
            { name: 'label', label: '分集名称', type: 'text', def: '第 1 集' },
            { name: 'src', label: '分集地址', type: 'text', ph: 'mp4 / webm / m3u8 或 B站 / YouTube 链接' },
            { name: 'poster', label: '分集封面（可选）', type: 'text', ph: '不填写则使用默认封面或视频首帧' }
          ]
        },
        {
          name: 'routes',
          addText: '线路与分集列表（多线路视频）',
          desc: '相同「线路名称」的分集会合并到同一个 [route] 中，例如分别填 哔哩哔哩 / YouTube / MP4 / WebM',
          showIf: function (v) { return v.mode === 'routes'; },
          fields: [
            { name: 'route', label: '线路名称', type: 'text', ph: '如 哔哩哔哩 / YouTube / MP4 / WebM' },
            { name: 'label', label: '分集名称', type: 'text', def: '第 1 集' },
            { name: 'src', label: '视频地址', type: 'text', ph: 'mp4 / webm / m3u8 或 B站 / YouTube 链接' },
            { name: 'poster', label: '分集封面（可选）', type: 'text', ph: '不填写则使用默认封面或视频首帧' }
          ]
        }
      ],
      build: function (v) {
        var cleanItem = function (it) {
          return {
            route: String(it.route || '').trim(),
            label: String(it.label || '').trim(),
            src: String(it.src || '').trim(),
            poster: String(it.poster || '').trim()
          };
        };
        var episodeLine = function (it) {
          var ea = buildAttrs([['label', it.label], ['src', it.src], ['poster', it.poster]]);
          return '[episode' + (ea ? ' ' + ea : '') + ']';
        };
        var headAttrs = buildAttrs([['title', v.title], ['poster', v.poster]]);
        var head = '[video' + (headAttrs ? ' ' + headAttrs : '') + ']';

        if (v.mode === 'episodes') {
          var eps = (v.episodes || []).map(cleanItem).filter(function (it) { return it.src !== ''; });
          if (eps.length) {
            return head + '\n' + eps.map(episodeLine).join('\n') + '\n[/video]';
          }
        } else if (v.mode === 'routes') {
          var items = (v.routes || []).map(cleanItem).filter(function (it) { return it.src !== ''; });
          if (items.length) {
            var order = [];
            var map = {};
            var lastRoute = '';
            items.forEach(function (it) {
              var name = it.route || lastRoute || '线路 1';
              lastRoute = name;
              if (!map[name]) {
                map[name] = [];
                order.push(name);
              }
              map[name].push(it);
            });
            if (order.length === 1) {
              return head + '\n' + map[order[0]].map(episodeLine).join('\n') + '\n[/video]';
            }
            var blocks = order.map(function (name) {
              return '[route label="' + name + '"]\n' + map[name].map(episodeLine).join('\n') + '\n[/route]';
            });
            return head + '\n' + blocks.join('\n') + '\n[/video]';
          }
        }
        var single = buildAttrs([['title', v.title], ['src', v.src], ['poster', v.poster]]);
        return '[video' + (single ? ' ' + single : '') + ']';
      }
    },
    music: {
      label: '音乐卡片',
      desc: '平台歌曲或手动音频',
      fields: [
        { name: 'platform', label: '来源', type: 'select', def: 'wy',
          options: [['wy', '网易云'], ['tx', 'QQ音乐'], ['kg', '酷狗'], ['manual', '手动音频']] },
        { name: 'wy', label: '网易云歌曲 ID', type: 'text', showIf: function (v) { return v.platform === 'wy'; } },
        { name: 'tx', label: 'QQ音乐歌曲 ID', type: 'text', showIf: function (v) { return v.platform === 'tx'; } },
        { name: 'kg', label: '酷狗歌曲 Hash', type: 'text', showIf: function (v) { return v.platform === 'kg'; } },
        { name: 'title', label: '歌名', type: 'text', def: '歌名', showIf: function (v) { return v.platform === 'manual'; } },
        { name: 'artist', label: '歌手', type: 'text', def: '歌手', showIf: function (v) { return v.platform === 'manual'; } },
        { name: 'url', label: '音频地址', type: 'text', def: '/歌曲.mp3', showIf: function (v) { return v.platform === 'manual'; } },
        { name: 'pic', label: '封面图（可选）', type: 'text', showIf: function (v) { return v.platform === 'manual'; } }
      ],
      build: function (v) {
        if (v.platform === 'manual') {
          var a = buildAttrs([['title', v.title], ['artist', v.artist], ['url', v.url], ['pic', v.pic]]);
          return '[music' + (a ? ' ' + a : '') + ']';
        }
        var id = String(v[v.platform] || '').trim();
        if (!id) {
          return '[music ' + v.platform + '="ID"]';
        }
        return '[music ' + v.platform + '="' + id + '"]';
      }
    },
    post: {
      label: '文章引用',
      desc: '引用站内文章卡片',
      fields: [
        { name: 'cid', label: '文章 CID', type: 'number', def: '' }
      ],
      build: function (v) {
        return '[post cid="' + (v.cid || '') + '"]';
      }
    },
    page: {
      label: '页面引用',
      desc: '引用站内独立页面卡片',
      fields: [
        { name: 'cid', label: '页面 CID', type: 'number', def: '' }
      ],
      build: function (v) {
        return '[page cid="' + (v.cid || '') + '"]';
      }
    }
  };

  /* ==================== 模态框逻辑 ==================== */
  var state = {
    type: 'button',
    textarea: null,
    modal: null,
    form: null,
    preview: null,
    repeatGroups: []
  };

  var owoState = {
    modal: null,
    folders: null,
    grid: null,
    loaded: false,
    loading: false,
    data: null
  };

  function getSelection() {
    var ta = state.textarea;
    if (!ta) return '';
    return ta.value.substring(ta.selectionStart, ta.selectionEnd);
  }

  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (k) {
        if (k === 'class') node.className = attrs[k];
        else if (k === 'html') node.innerHTML = attrs[k];
        else node.setAttribute(k, attrs[k]);
      });
    }
    (children || []).forEach(function (c) {
      node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
    });
    return node;
  }

  function fieldEl(field, value) {
    var wrap = el('div', { class: 'xpro-sc-field' });
    var label = el('label', {}, [field.label || field.name]);
    wrap.appendChild(label);

    var input;
    if (field.type === 'select') {
      input = el('select', { class: 'xpro-sc-input', name: field.name });
      (field.options || []).forEach(function (opt) {
        var o = el('option', { value: opt[0] }, [opt[1]]);
        if (String(value) === String(opt[0])) o.setAttribute('selected', 'selected');
        input.appendChild(o);
      });
    } else if (field.type === 'checkbox') {
      input = el('input', { class: 'xpro-sc-input', type: 'checkbox', name: field.name });
      if (value) input.setAttribute('checked', 'checked');
      wrap.appendChild(el('label', { class: 'xpro-sc-check' }, [input, field.label || field.name]));
      wrap.removeChild(label);
      return wrap;
    } else if (field.type === 'textarea') {
      input = el('textarea', { class: 'xpro-sc-input', name: field.name });
      input.value = value || '';
    } else if (field.type === 'number') {
      input = el('input', { class: 'xpro-sc-input', type: 'number', name: field.name });
      if (value !== undefined && value !== null) input.value = value;
    } else {
      input = el('input', { class: 'xpro-sc-input', type: 'text', name: field.name });
      if (value !== undefined && value !== null) input.value = value;
    }
    if (field.ph) input.setAttribute('placeholder', field.ph);
    wrap.appendChild(input);
    if (field.help) wrap.appendChild(el('span', { class: 'xpro-sc-help' }, [field.help]));
    return wrap;
  }

  function renderRepeatItem(container, repeat, values, idx) {
    var item = el('div', { class: 'xpro-sc-repeat-item', 'data-idx': String(idx) });
    repeat.fields.forEach(function (f) {
      item.appendChild(fieldEl(f, values[f.name] !== undefined ? values[f.name] : f.def));
    });
    var del = el('button', { class: 'xpro-sc-del', type: 'button', title: '删除该项', html: '&times;' });
    del.addEventListener('click', function () {
      item.remove();
      state.form.dispatchEvent(new Event('input', { bubbles: true }));
    });
    item.appendChild(del);
    container.appendChild(item);
  }

  function getRepeatDefs(def) {
    if (def.repeats) {
      return def.repeats.map(function (group, idx) {
        return {
          name: group.name || ('items' + (idx || '')),
          addText: group.addText,
          desc: group.desc,
          fields: group.fields,
          showIf: group.showIf
        };
      });
    }
    if (def.repeat) {
      return [{
        name: def.repeat.name || 'items',
        addText: def.repeat.addText,
        desc: def.repeat.desc,
        fields: def.repeat.fields,
        showIf: def.repeat.showIf
      }];
    }
    return [];
  }

  function renderRepeatGroup(repeat) {
    var wrap = el('div', { class: 'xpro-sc-repeat-group', 'data-repeat': repeat.name });
    var head = el('div', { class: 'xpro-sc-repeat-head' });
    head.appendChild(el('label', {}, [repeat.addText || '添加条目']));
    var list = el('div', { class: 'xpro-sc-repeat-list' });
    var addBtn = el('button', { class: 'xpro-sc-add-btn', type: 'button' }, ['+ 添加']);
    addBtn.addEventListener('click', function () {
      renderRepeatItem(list, repeat, {}, list.children.length);
      state.form.dispatchEvent(new Event('input', { bubbles: true }));
    });
    head.appendChild(addBtn);
    wrap.appendChild(head);
    if (repeat.desc) wrap.appendChild(el('span', { class: 'xpro-sc-help' }, [repeat.desc]));
    wrap.appendChild(list);
    renderRepeatItem(list, repeat, {}, 0);
    state.repeatGroups.push({ def: repeat, wrap: wrap, list: list });
    return wrap;
  }

  function renderForm() {
    var def = SHORTCODES[state.type];
    state.form.innerHTML = '';
    state.repeatGroups = [];
    if (!def) return;

    var defs = def.fields || [];

    defs.forEach(function (f) {
      var wrap = fieldEl(f, f.def);
      if (f.showIf) wrap.setAttribute('data-showif', '1');
      state.form.appendChild(wrap);
    });

    getRepeatDefs(def).forEach(function (group) {
      var wrap = renderRepeatGroup(group);
      state.form.appendChild(wrap);
    });

    state.form.addEventListener('input', function () {
      applyShowIf();
      renderPreview();
    });
    state.form.addEventListener('change', function () {
      applyShowIf();
      renderPreview();
    });
    applyShowIf();
  }

  function applyShowIf() {
    var values = collectValues();
    Array.prototype.forEach.call(state.form.querySelectorAll('[data-showif]'), function (wrap) {
      var input = wrap.querySelector('.xpro-sc-input');
      var name = input ? input.getAttribute('name') : '';
      var field = null;
      (SHORTCODES[state.type].fields || []).forEach(function (f) {
        if (f.name === name) field = f;
      });
      wrap.style.display = field && field.showIf && !field.showIf(values) ? 'none' : '';
    });
    state.repeatGroups.forEach(function (group) {
      if (group.def.showIf) {
        group.wrap.style.display = group.def.showIf(values) ? '' : 'none';
      }
    });
  }

  function collectValues() {
    var def = SHORTCODES[state.type];
    var values = {};
    (def.fields || []).forEach(function (f) {
      var input = state.form.querySelector('[name="' + f.name + '"]');
      if (!input) return;
      if (f.type === 'checkbox') values[f.name] = input.checked;
      else values[f.name] = input.value.trim();
    });
    state.repeatGroups.forEach(function (group) {
      var items = [];
      Array.prototype.forEach.call(group.list.querySelectorAll('.xpro-sc-repeat-item'), function (item) {
        var it = {};
        group.def.fields.forEach(function (f) {
          var input = item.querySelector('[name="' + f.name + '"]');
          if (!input) return;
          if (f.type === 'checkbox') it[f.name] = input.checked;
          else it[f.name] = input.value.trim();
        });
        items.push(it);
      });
      values[group.def.name] = items;
    });
    return values;
  }

  function renderPreview() {
    var def = SHORTCODES[state.type];
    var values = collectValues();
    var code = def.build(values, getSelection());
    state.preview.value = code;
  }

  function insertCode() {
    var ta = state.textarea;
    if (!ta) return;
    var def = SHORTCODES[state.type];
    if (def && typeof def.insert === 'function') {
      def.insert(collectValues());
      close();
      return;
    }
    var code = state.preview.value;
    var start = ta.selectionStart;
    var end = ta.selectionEnd;
    ta.value = ta.value.substring(0, start) + code + ta.value.substring(end);
    var pos = start + code.length;
    ta.setSelectionRange(pos, pos);
    ta.focus();
    try {
      ta.dispatchEvent(new Event('input', { bubbles: true }));
    } catch (e) { /* 忽略 */ }
    close();
  }

  function close() {
    state.modal.classList.remove('open');
    document.body.style.overflow = '';
  }

  function open() {
    if (!state.textarea) return;
    renderForm();
    renderPreview();
    state.modal.classList.add('open');
    document.body.style.overflow = 'hidden';
  }

  function buildModal() {
    var overlay = el('div', { class: 'xpro-sc-overlay', id: 'xpro-sc-overlay' });
    var modal = el('div', { class: 'xpro-sc-modal' });

    var head = el('div', { class: 'xpro-sc-head' });
    head.appendChild(el('h3', {}, ['插入短代码']));
    var closeBtn = el('button', { class: 'xpro-sc-close', type: 'button', title: '关闭', html: '&times;' });
    closeBtn.addEventListener('click', close);
    head.appendChild(closeBtn);
    modal.appendChild(head);

    var types = el('div', { class: 'xpro-sc-types' });
    Object.keys(SHORTCODES).forEach(function (key) {
      var btn = el('button', {
        class: 'xpro-sc-type-btn' + (key === state.type ? ' active' : ''),
        type: 'button',
        'data-type': key
      }, [SHORTCODES[key].label]);
      btn.addEventListener('click', function () {
        state.type = key;
        Array.prototype.forEach.call(types.querySelectorAll('.xpro-sc-type-btn'), function (b) {
          b.classList.toggle('active', b.getAttribute('data-type') === key);
        });
        renderForm();
        renderPreview();
      });
      types.appendChild(btn);
    });
    modal.appendChild(types);

    var body = el('div', { class: 'xpro-sc-body' });
    var form = el('div', { class: 'xpro-sc-form' });
    body.appendChild(form);
    modal.appendChild(body);

    var previewWrap = el('div', { class: 'xpro-sc-preview' });
    previewWrap.appendChild(el('label', {}, ['预览']));
    var preview = el('textarea', { class: 'xpro-sc-preview-input', readonly: 'readonly', spellcheck: 'false' });
    previewWrap.appendChild(preview);
    modal.appendChild(previewWrap);

    var foot = el('div', { class: 'xpro-sc-foot' });
    var cancelBtn = el('button', { class: 'xpro-sc-btn', type: 'button' }, ['取消']);
    cancelBtn.addEventListener('click', close);
    var insertBtn = el('button', { class: 'xpro-sc-btn primary', type: 'button' }, ['插入']);
    insertBtn.addEventListener('click', insertCode);
    foot.appendChild(cancelBtn);
    foot.appendChild(insertBtn);
    modal.appendChild(foot);

    overlay.appendChild(modal);
    document.body.appendChild(overlay);

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && overlay.classList.contains('open')) close();
    });

    state.modal = overlay;
    state.form = form;
    state.preview = preview;
  }

  /* ==================== owo 表情选择器 ==================== */
  function getOwoConfig() {
    var cfg = window.XPRO_EDITOR_OWO || {};
    var themeUrl = String(cfg.themeUrl || '').replace(/\/+$/, '');
    if (!themeUrl) {
      var scripts = document.getElementsByTagName('script');
      for (var i = 0; i < scripts.length; i++) {
        var src = scripts[i].getAttribute('src') || '';
        var idx = src.indexOf('/libs/libs.js');
        if (idx !== -1) {
          themeUrl = src.substring(0, idx);
          break;
        }
      }
    }
    return {
      api: String(cfg.api || '') || (themeUrl ? themeUrl + '/libs/OwoApi.php' : ''),
      cdn: String(cfg.cdn || 'bilibili'),
      themeUrl: themeUrl
    };
  }

  function resolveOwoSrc(item) {
    if (!item) return '';
    var cfg = getOwoConfig();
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
    return cfg.themeUrl + '/' + iconPath.replace(/^\/+/, '');
  }

  function insertTextAtCursor(text) {
    if (!text) return;
    var ta = state.textarea;
    if (!ta) return;
    var start = typeof ta.selectionStart === 'number' ? ta.selectionStart : ta.value.length;
    var end = typeof ta.selectionEnd === 'number' ? ta.selectionEnd : ta.value.length;
    ta.value = ta.value.substring(0, start) + text + ta.value.substring(end);
    var pos = start + text.length;
    try {
      ta.setSelectionRange(pos, pos);
    } catch (e) { /* 忽略 */ }
    ta.focus();
    try {
      ta.dispatchEvent(new Event('input', { bubbles: true }));
    } catch (e) { /* 忽略 */ }
  }

  /* ==================== Markdown 工具栏按钮（任务列表 / 脚注 / 目录树） ==================== */
  var mdDialog = null;
  var mdDialogBackground = null;
  var mdDialogKeyHandler = null;

  function closeMdDialog() {
    if (mdDialog && mdDialog.parentNode) {
      mdDialog.parentNode.removeChild(mdDialog);
    }
    if (mdDialogBackground && mdDialogBackground.parentNode) {
      mdDialogBackground.parentNode.removeChild(mdDialogBackground);
    }
    if (mdDialogKeyHandler) {
      document.removeEventListener('keydown', mdDialogKeyHandler);
      mdDialogKeyHandler = null;
    }
    mdDialog = null;
    mdDialogBackground = null;
  }

  function openMdDialog(options) {
    closeMdDialog();
    var ta = state.textarea;
    if (!ta) return;

    var background = document.createElement('div');
    background.className = 'wmd-prompt-background';
    background.style.position = 'fixed';
    background.style.left = '0';
    background.style.top = '0';
    background.style.width = '100%';
    background.style.height = '100%';
    background.style.zIndex = '1000';
    background.style.opacity = '0.5';
    background.style.backgroundColor = '#000';
    document.body.appendChild(background);

    var dialog = document.createElement('div');
    dialog.className = 'wmd-prompt-dialog xpro-md-dialog';
    dialog.setAttribute('role', 'dialog');
    dialog.setAttribute('aria-modal', 'true');

    var head = document.createElement('div');
    head.innerHTML = '<p><b>' + options.title + '</b></p><p>' + options.desc + '</p>';
    dialog.appendChild(head);

    var form = document.createElement('form');
    form.innerHTML = options.fields;
    dialog.appendChild(form);

    var confirmBtn = document.createElement('button');
    confirmBtn.type = 'button';
    confirmBtn.className = 'btn btn-s primary';
    confirmBtn.innerHTML = '确定';
    form.appendChild(confirmBtn);

    var cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'btn btn-s';
    cancelBtn.innerHTML = '取消';
    form.appendChild(cancelBtn);

    function submit() {
      var values = options.collect ? options.collect(form) : {};
      closeMdDialog();
      if (options.onConfirm) {
        options.onConfirm(values);
      }
    }

    confirmBtn.addEventListener('click', function (e) {
      e.preventDefault();
      submit();
    });
    cancelBtn.addEventListener('click', function (e) {
      e.preventDefault();
      closeMdDialog();
    });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      submit();
    });

    mdDialogKeyHandler = function (e) {
      var key = e.keyCode || e.which;
      if (key === 27) {
        closeMdDialog();
      }
    };
    document.addEventListener('keydown', mdDialogKeyHandler);

    mdDialog = dialog;
    mdDialogBackground = background;
    document.body.appendChild(dialog);

    if (options.init) {
      options.init(form);
    }

    var focusEl = form.querySelector(options.focus || 'input[type="text"], textarea');
    if (focusEl) {
      focusEl.focus();
      if (typeof focusEl.select === 'function') {
        try {
          focusEl.select();
        } catch (e) { /* 忽略 */ }
      }
    }
  }

  function openTaskDialog() {
    openMdDialog({
      title: '插入任务列表',
      desc: '每行输入一个任务，可设置勾选状态',
      fields:
        '<div class="xpro-md-field">' +
          '<label for="xpro-md-task-status">状态</label>' +
          '<select id="xpro-md-task-status" name="status">' +
            '<option value="">未完成</option>' +
            '<option value="x">已完成</option>' +
          '</select>' +
        '</div>' +
        '<div class="xpro-md-field">' +
          '<label for="xpro-md-task-content">任务内容（每行一个任务）</label>' +
          '<textarea id="xpro-md-task-content" name="content">任务内容</textarea>' +
        '</div>',
      focus: '#xpro-md-task-content',
      collect: function (form) {
        return {
          status: form.querySelector('[name="status"]').value,
          content: form.querySelector('[name="content"]').value
        };
      },
      onConfirm: function (values) {
        var mark = values.status === 'x' ? 'x' : ' ';
        var raw = String(values.content || '').trim();
        if (raw === '') {
          var sel = getSelection();
          raw = sel && sel.trim() !== '' ? sel.trim() : '任务内容';
        }
        var lines = raw.split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean);
        if (!lines.length) {
          lines = ['任务内容'];
        }
        var code = lines.map(function (l) { return '- [' + mark + '] ' + l; }).join('\n');
        insertTextAtCursor(code);
      }
    });
  }

  function openFootnoteDialog() {
    openMdDialog({
      title: '插入脚注',
      desc: '引用将插入到光标处，脚注定义追加到正文末尾',
      fields:
        '<div class="xpro-md-field">' +
          '<label for="xpro-md-footnote-label">脚注标记（可选，留空自动编号）</label>' +
          '<input type="text" id="xpro-md-footnote-label" name="label" placeholder="如 1 或 note">' +
        '</div>' +
        '<div class="xpro-md-field">' +
          '<label for="xpro-md-footnote-content">脚注内容</label>' +
          '<textarea id="xpro-md-footnote-content" name="content">脚注内容</textarea>' +
        '</div>',
      focus: '#xpro-md-footnote-content',
      collect: function (form) {
        return {
          label: form.querySelector('[name="label"]').value,
          content: form.querySelector('[name="content"]').value
        };
      },
      onConfirm: function (values) {
        var ta = state.textarea;
        if (!ta) return;
        var label = footnoteLabel(values.label);
        var content = footnoteContent(values.content);
        var ref = '[^' + label + ']';
        var def = '[^' + label + ']: ' + content;
        var value = ta.value;
        var start = ta.selectionStart;
        var end = ta.selectionEnd;
        var updated = value.substring(0, start) + ref + value.substring(end);
        var trimmed = updated.replace(/\s+$/, '');
        updated = trimmed + (trimmed === '' ? '' : '\n\n') + def + '\n';
        ta.value = updated;
        var pos = start + ref.length;
        ta.setSelectionRange(pos, pos);
        ta.focus();
        try {
          ta.dispatchEvent(new Event('input', { bubbles: true }));
        } catch (e) { /* 忽略 */ }
      }
    });
  }

  function openSupSubDialog(kind) {
    var isSup = kind === 'sup';
    var sel = getSelection().trim().replace(/\s+/g, '');
    var defaultContent = sel !== '' ? sel : (isSup ? '上标内容' : '下标内容');
    var mark = isSup ? '^' : '~';
    openMdDialog({
      title: isSup ? '插入上标' : '插入下标',
      desc: '输入内容（不能包含空格）',
      fields:
        '<div class="xpro-md-field">' +
          '<label for="xpro-md-supsub-content">' + (isSup ? '上标内容' : '下标内容') + '</label>' +
          '<input type="text" id="xpro-md-supsub-content" name="content">' +
        '</div>',
      focus: '#xpro-md-supsub-content',
      init: function (form) {
        var input = form.querySelector('[name="content"]');
        if (input) {
          input.value = defaultContent;
        }
      },
      collect: function (form) {
        return { content: form.querySelector('[name="content"]').value };
      },
      onConfirm: function (values) {
        var content = String(values.content || '').trim().replace(/\s+/g, '');
        if (content === '') {
          content = isSup ? '上标内容' : '下标内容';
        }
        insertTextAtCursor(mark + content + mark);
      }
    });
  }

  function openDefinitionListDialog() {
    openMdDialog({
      title: '插入定义列表',
      desc: '每行输入一个术语和定义，生成定义列表',
      fields:
        '<div class="xpro-md-field">' +
          '<label for="xpro-md-deflist-terms">术语（每行一个术语）</label>' +
          '<textarea id="xpro-md-deflist-terms" name="terms">术语</textarea>' +
        '</div>' +
        '<div class="xpro-md-field">' +
          '<label for="xpro-md-deflist-defs">定义（每行一个定义）</label>' +
          '<textarea id="xpro-md-deflist-defs" name="defs">定义内容</textarea>' +
        '</div>',
      focus: '#xpro-md-deflist-terms',
      collect: function (form) {
        return {
          terms: form.querySelector('[name="terms"]').value,
          defs: form.querySelector('[name="defs"]').value
        };
      },
      onConfirm: function (values) {
        var terms = String(values.terms || '').split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean);
        var defs = String(values.defs || '').split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean);
        if (!terms.length) {
          terms = ['术语'];
        }
        if (!defs.length) {
          defs = ['定义内容'];
        }
        var lines = terms.concat(defs.map(function (d) { return ': ' + d; }));
        insertTextAtCursor(lines.join('\n'));
      }
    });
  }

  function createToolbarButton(id, title, text, onClick) {
    var li = document.createElement('li');
    li.className = 'wmd-button xpro-md-tool';
    li.id = id;
    li.title = title;
    var span = document.createElement('span');
    span.textContent = text;
    li.appendChild(span);
    li.addEventListener('click', function (e) {
      e.preventDefault();
      onClick();
    });
    return li;
  }

  function injectMarkdownToolbar() {
    if (!state.textarea) return true;
    var bar = document.getElementById('wmd-button-bar');
    var nativeRow = document.getElementById('wmd-button-row') || document.querySelector('#wmd-button-bar .wmd-button-row');
    if (!bar || !nativeRow) return false;
    if (document.getElementById('xpro-md-row')) return true;
    var row = document.createElement('ul');
    row.id = 'xpro-md-row';
    row.className = 'xpro-md-row';
    row.appendChild(createToolbarButton('xpro-md-sup-button', '上标', '上标', function () {
      openSupSubDialog('sup');
    }));
    row.appendChild(createToolbarButton('xpro-md-sub-button', '下标', '下标', function () {
      openSupSubDialog('sub');
    }));
    row.appendChild(createToolbarButton('xpro-md-deflist-button', '定义列表', '定义列表', openDefinitionListDialog));
    row.appendChild(createToolbarButton('xpro-md-task-button', '任务列表', '任务列表', openTaskDialog));
    row.appendChild(createToolbarButton('xpro-md-footnote-button', '脚注', '脚注', openFootnoteDialog));
    row.appendChild(createToolbarButton('xpro-md-toc-button', '目录树', '目录树', function () {
      insertTextAtCursor('[toc]');
    }));
    bar.appendChild(row);
    return true;
  }

  function watchMarkdownToolbar() {
    if (injectMarkdownToolbar()) return;
    if (typeof MutationObserver === 'undefined') {
      var tries = 0;
      var timer = setInterval(function () {
        tries++;
        if (injectMarkdownToolbar() || tries >= 100) {
          clearInterval(timer);
        }
      }, 100);
      return;
    }
    var observer = new MutationObserver(function () {
      if (injectMarkdownToolbar()) {
        observer.disconnect();
      }
    });
    observer.observe(document.body, { childList: true, subtree: true });
  }

  function owoMessage(text) {
    if (!owoState.grid) return;
    owoState.grid.innerHTML = '';
    owoState.grid.appendChild(el('div', { class: 'xpro-owo-empty' }, [text]));
  }

  function renderOwoFolder(folder) {
    if (!owoState.data || !owoState.data[folder]) return;
    var pkg = owoState.data[folder];
    var items = pkg && pkg.container && pkg.container.length ? pkg.container : [];
    var type = pkg && pkg.type ? pkg.type : 'image';
    Array.prototype.forEach.call(owoState.folders.querySelectorAll('.xpro-owo-folder'), function (btn) {
      var active = btn.getAttribute('data-folder') === folder;
      btn.classList.toggle('active', active);
      btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    owoState.grid.innerHTML = '';
    if (!items.length) {
      owoMessage('暂无可用表情');
      return;
    }
    var frag = document.createDocumentFragment();
    for (var i = 0; i < items.length; i++) {
      var item = items[i];
      if (!item || typeof item !== 'object') continue;
      var text = item.text || '';
      var value = item.data || '';
      var btn = el('button', { class: 'xpro-owo-item', type: 'button' });
      if (type === 'image') {
        var img = document.createElement('img');
        img.alt = text;
        img.loading = 'lazy';
        img.decoding = 'async';
        img.draggable = false;
        img.referrerPolicy = 'no-referrer';
        img.src = resolveOwoSrc(item);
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
    owoState.grid.appendChild(frag);
  }

  function renderOwo(data) {
    var folders = Object.keys(data);
    owoState.data = data;
    owoState.folders.innerHTML = '';
    if (!folders.length) {
      owoMessage('暂无可用表情');
      return;
    }
    var frag = document.createDocumentFragment();
    folders.forEach(function (folder, index) {
      var btn = el('button', {
        class: 'xpro-owo-folder' + (index === 0 ? ' active' : ''),
        type: 'button',
        'data-folder': folder,
        role: 'tab',
        'aria-selected': index === 0 ? 'true' : 'false'
      }, [folder]);
      frag.appendChild(btn);
    });
    owoState.folders.appendChild(frag);
    renderOwoFolder(folders[0]);
  }

  function loadOwo() {
    if (owoState.loaded || owoState.loading) return;
    var cfg = getOwoConfig();
    if (!cfg.api) {
      owoMessage('未配置表情数据');
      return;
    }
    owoState.loading = true;
    owoMessage('加载中...');
    fetch(cfg.api, { credentials: 'same-origin' })
      .then(function (res) {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
      })
      .then(function (data) {
        if (!data || typeof data !== 'object' || Array.isArray(data)) {
          throw new Error('Invalid OwO data');
        }
        owoState.loading = false;
        owoState.loaded = true;
        renderOwo(data);
      })
      .catch(function () {
        owoState.loading = false;
        owoMessage('表情加载失败，请重试');
      });
  }

  function openOwo() {
    if (!state.textarea || !owoState.modal) return;
    owoState.modal.classList.add('open');
    document.body.style.overflow = 'hidden';
    loadOwo();
  }

  function closeOwo() {
    if (!owoState.modal) return;
    owoState.modal.classList.remove('open');
    document.body.style.overflow = '';
  }

  function buildOwoModal() {
    var overlay = el('div', { class: 'xpro-sc-overlay', id: 'xpro-owo-overlay' });
    var modal = el('div', { class: 'xpro-sc-modal xpro-owo-modal' });

    var head = el('div', { class: 'xpro-sc-head' });
    head.appendChild(el('h3', {}, ['插入 owo 表情']));
    var closeBtn = el('button', { class: 'xpro-sc-close', type: 'button', title: '关闭', html: '&times;' });
    closeBtn.addEventListener('click', closeOwo);
    head.appendChild(closeBtn);
    modal.appendChild(head);

    var body = el('div', { class: 'xpro-sc-body' });
    body.appendChild(el('div', { class: 'xpro-owo-hint' }, ['点击表情即可插入到编辑器光标处']));
    var folders = el('div', { class: 'xpro-owo-folders', role: 'tablist', 'aria-label': 'owo 表情分组' });
    var grid = el('div', { class: 'xpro-owo-grid' });
    body.appendChild(folders);
    body.appendChild(grid);
    modal.appendChild(body);

    var foot = el('div', { class: 'xpro-sc-foot' });
    var closeFootBtn = el('button', { class: 'xpro-sc-btn', type: 'button' }, ['关闭']);
    closeFootBtn.addEventListener('click', closeOwo);
    foot.appendChild(closeFootBtn);
    modal.appendChild(foot);

    overlay.appendChild(modal);
    document.body.appendChild(overlay);

    overlay.addEventListener('click', function (e) {
      if (e.target === overlay) closeOwo();
    });
    folders.addEventListener('click', function (e) {
      var target = e.target;
      if (!target || !target.closest) return;
      var folderBtn = target.closest('.xpro-owo-folder');
      if (folderBtn && folders.contains(folderBtn)) {
        e.preventDefault();
        renderOwoFolder(folderBtn.getAttribute('data-folder'));
      }
    });
    grid.addEventListener('click', function (e) {
      var target = e.target;
      if (!target || !target.closest) return;
      var owoBtn = target.closest('.xpro-owo-item');
      if (!owoBtn || !grid.contains(owoBtn)) return;
      e.preventDefault();
      var shortcode = owoBtn.getAttribute('data-owo') || '';
      if (!shortcode) return;
      insertTextAtCursor(shortcode);
      closeOwo();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && overlay.classList.contains('open')) closeOwo();
    });

    owoState.modal = overlay;
    owoState.folders = folders;
    owoState.grid = grid;
  }

  function init() {
    state.textarea = document.querySelector('textarea#text');
    if (!state.textarea) {
      return;
    }
    buildModal();
    buildOwoModal();

    function createOwoButton(tag, attrs) {
      var btn = el(tag, attrs, ['owo 表情']);
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        openOwo();
      });
      return btn;
    }

    /* 独立按钮：位于 #wmd-button-bar 之上、.mono url-slug 之下 */
    var slugRow = document.querySelector('.mono.url-slug');
    if (slugRow) {
      var fab = el('button', { type: 'button', id: 'xpro-sc-fab', title: '插入主题短代码' }, ['插入短代码']);
      fab.addEventListener('click', function (e) {
        e.preventDefault();
        open();
      });
      slugRow.insertAdjacentElement('afterend', fab);
      fab.insertAdjacentElement('afterend', createOwoButton('button', {
        type: 'button',
        id: 'xpro-owo-fab',
        title: '插入 owo 表情'
      }));
    } else {
      /* 兜底：WMD 编辑器工具栏 */
      var row = document.getElementById('wmd-button-row') ||
        document.querySelector('#wmd-button-bar .wmd-button-row');
      if (row) {
        var fab = el('li', { class: 'wmd-button', id: 'xpro-sc-fab', title: '插入主题短代码' }, ['插入短代码']);
        fab.addEventListener('click', function (e) {
          e.preventDefault();
          open();
        });
        row.appendChild(fab);
        row.appendChild(createOwoButton('li', {
          class: 'wmd-button',
          id: 'xpro-owo-fab',
          title: '插入 owo 表情'
        }));
      }
    }

    watchMarkdownToolbar();

    window.XProShortcodeHelper = {
      open: open,
      close: close,
      insert: insertCode,
      openOwo: openOwo,
      closeOwo: closeOwo,
      types: Object.keys(SHORTCODES)
    };
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
