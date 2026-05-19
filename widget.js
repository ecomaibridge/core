/**
 * EcomAIBridge - AI Shopping Assistant Widget
 *
 * Embeddable chat widget that connects to an EcomAIBridge instance.
 *
 * Usage:
 *   <script src="https://example.com/ecomaibridge/widget.js"></script>
 *
 * Optional configuration (before loading script):
 *   <script>
 *     window.EcomAIBridge = {
 *       position: 'right',       // 'right' or 'left'
 *       theme: '#2563eb',        // Primary color
 *       title: 'My Store Assistant',
 *       placeholder: 'Ask about our products...',
 *       welcome: 'Hi! I\'m the shopping assistant for My Store. How can I help you today?',
 *     };
 *   </script>
 */
(function () {
  'use strict';

  // Detect the bridge URL from the script's src attribute
  var scripts = document.getElementsByTagName('script');
  var scriptSrc = '';
  for (var i = 0; i < scripts.length; i++) {
    if (scripts[i].src && scripts[i].src.indexOf('widget.js') !== -1) {
      scriptSrc = scripts[i].src;
      break;
    }
  }
  var bridgeBase = scriptSrc.replace(/\/widget\.js.*$/, '');
  var chatEndpoint = bridgeBase + '/ai/chat';
  var configEndpoint = bridgeBase + '/ai/widget-config.json';

  // Local overrides (optional)
  var cfg = window.EcomAIBridge || {};

  // Persistence — survive same-tab navigation for 60 min
  var STORAGE_KEY = 'eab_chat_v1';
  var TTL_MS      = 60 * 60 * 1000;
  var MAX_HISTORY = 10;
  var messageLog  = [];

  function loadStoredLog() {
    try {
      var raw = window.localStorage.getItem(STORAGE_KEY);
      if (!raw) return null;
      var parsed = JSON.parse(raw);
      if (!parsed || parsed.v !== 1 || !Array.isArray(parsed.msgs)) return null;
      if (typeof parsed.ts !== 'number' || (Date.now() - parsed.ts) > TTL_MS) {
        try { window.localStorage.removeItem(STORAGE_KEY); } catch (e) {}
        return null;
      }
      return parsed.msgs;
    } catch (e) { return null; }
  }

  function saveLog() {
    try {
      window.localStorage.setItem(STORAGE_KEY, JSON.stringify({
        v: 1, ts: Date.now(), msgs: messageLog
      }));
    } catch (e) { /* quota / private mode — fail silently */ }
  }

  // State
  var isOpen = false;
  var isLoading = false;
  var messages = [];
  var conversationHistory = [];

  var CURRENCY_SYMBOLS = {
    USD:'$', CAD:'C$', AUD:'A$', SGD:'S$', NZD:'NZ$', HKD:'HK$',
    EUR:'€', GBP:'£', INR:'₹', JPY:'¥', CNY:'¥', KRW:'₩',
    BRL:'R$', MXN:'$', RUB:'₽', TRY:'₺', ZAR:'R',
    AED:'AED ', SAR:'SAR ', PKR:'Rs ', BDT:'৳', LKR:'Rs ',
    THB:'฿', PHP:'₱', IDR:'Rp', MYR:'RM', VND:'₫',
    CHF:'CHF ', SEK:'kr ', NOK:'kr ', DKK:'kr ', PLN:'zł '
  };

  function currencySymbol(code) {
    var c = String(code || 'USD').toUpperCase();
    return CURRENCY_SYMBOLS[c] || (c + ' ');
  }

  // Fetch config from bridge, then initialize widget
  function initWidget(serverCfg) {
    var sc = (serverCfg && serverCfg.success) ? serverCfg.data : {};
    // If chat is disabled on the server, don't render the widget
    if (sc.enabled === false && !cfg.force) return;

    var storeName = sc.title || cfg.title || 'Shopping Assistant';
    var config = {
      position: cfg.position || sc.position || 'right',
      theme: cfg.theme || sc.theme || '#2563eb',
      title: storeName,
      placeholder: cfg.placeholder || sc.placeholder || 'Ask about our products...',
      welcome: cfg.welcome || sc.welcome || "Hi! I'm the shopping assistant for " + storeName + ". How can I help you today?",
      zIndex: cfg.zIndex || 9999,
    };

    buildWidget(config);
  }

  // Try fetching server config; fall back to defaults on error
  try {
    var xhr = new XMLHttpRequest();
    xhr.open('GET', configEndpoint, true);
    xhr.timeout = 3000;
    xhr.onload = function () {
      try {
        initWidget(JSON.parse(xhr.responseText));
      } catch (e) {
        initWidget(null);
      }
    };
    xhr.onerror = function () { initWidget(null); };
    xhr.ontimeout = function () { initWidget(null); };
    xhr.send();
  } catch (e) {
    initWidget(null);
  }

  // Utility (needed before buildWidget)
  function escapeHtml(str) {
    if (!str) return '';
    var div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
  }

  function buildWidget(config) {

  // ============================
  // Inject CSS
  // ============================
  var style = document.createElement('style');
  style.textContent = '\
    #eab-widget-btn {\
      position: fixed;\
      bottom: 36px;\
      ' + config.position + ': 36px;\
      width: 54px;\
      height: 54px;\
      border-radius: 50%;\
      background: ' + config.theme + ';\
      color: #fff;\
      border: none;\
      cursor: pointer;\
      box-shadow: 0 4px 16px rgba(0,0,0,.2);\
      z-index: ' + config.zIndex + ';\
      display: flex;\
      align-items: center;\
      justify-content: center;\
      transition: transform .2s, box-shadow .2s;\
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;\
    }\
    #eab-widget-btn:hover {\
      transform: scale(1.08);\
      box-shadow: 0 6px 24px rgba(0,0,0,.25);\
    }\
    #eab-widget-btn svg {\
      width: 28px;\
      height: 28px;\
      fill: #fff;\
    }\
    #eab-widget-btn .eab-close-icon { display: none; }\
    #eab-widget-btn.eab-open .eab-chat-icon { display: none; }\
    #eab-widget-btn.eab-open .eab-close-icon { display: block; }\
    \
    #eab-widget-panel {\
      position: fixed;\
      bottom: 100px;\
      ' + config.position + ': 24px;\
      width: 380px;\
      max-width: calc(100vw - 48px);\
      height: 520px;\
      max-height: calc(100vh - 140px);\
      background: #fff;\
      border-radius: 16px;\
      box-shadow: 0 8px 32px rgba(0,0,0,.15);\
      z-index: ' + (config.zIndex - 1) + ';\
      display: none;\
      flex-direction: column;\
      overflow: hidden;\
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;\
      font-size: 14px;\
      line-height: 1.5;\
      color: #1f2937;\
    }\
    #eab-widget-panel.eab-open {\
      display: flex;\
    }\
    \
    .eab-header {\
      padding: 16px 20px;\
      background: ' + config.theme + ';\
      color: #fff;\
      display: flex;\
      align-items: center;\
      gap: 10px;\
      flex-shrink: 0;\
    }\
    .eab-header-icon {\
      width: 32px;\
      height: 32px;\
      background: rgba(255,255,255,.2);\
      border-radius: 50%;\
      display: flex;\
      align-items: center;\
      justify-content: center;\
      font-size: 16px;\
      flex-shrink: 0;\
    }\
    .eab-header-text h3 {\
      margin: 0;\
      font-size: 18px;\
      color: #fff;\
      font-weight: 600;\
    }\
    .eab-header-text p {\
      margin: 0;\
      font-size: 11px;\
      opacity: .8;\
    }\
    \
    .eab-messages {\
      flex: 1;\
      overflow-y: auto;\
      padding: 16px;\
      display: flex;\
      flex-direction: column;\
      gap: 12px;\
      scroll-behavior: smooth;\
    }\
    \
    .eab-msg {\
      max-width: 85%;\
      padding: 10px 14px;\
      border-radius: 12px;\
      font-size: 13px;\
      line-height: 1.5;\
      word-wrap: break-word;\
    }\
    .eab-msg-bot {\
      background: #f3f4f6;\
      color: #1f2937;\
      align-self: flex-start;\
      border-bottom-left-radius: 4px;\
    }\
    .eab-msg-user {\
      background: ' + config.theme + ';\
      color: #fff;\
      align-self: flex-end;\
      border-bottom-right-radius: 4px;\
    }\
    .eab-msg-bot strong { color: #111827; }\
    .eab-msg-bot em { font-style: italic; }\
    \
    .eab-product-cards {\
      display: flex;\
      flex-direction: column;\
      gap: 8px;\
      margin-top: 8px;\
    }\
    .eab-product-card {\
      display: flex;\
      gap: 10px;\
      padding: 10px;\
      background: #fff;\
      border: 1px solid #e5e7eb;\
      border-radius: 8px;\
      text-decoration: none;\
      color: inherit;\
      transition: border-color .2s, box-shadow .2s;\
    }\
    .eab-product-card:hover {\
      border-color: ' + config.theme + ';\
      box-shadow: 0 2px 8px rgba(0,0,0,.08);\
    }\
    .eab-product-img {\
      width: 56px;\
      height: 56px;\
      border-radius: 6px;\
      object-fit: cover;\
      background: #f9fafb;\
      flex-shrink: 0;\
    }\
    .eab-product-info {\
      flex: 1;\
      min-width: 0;\
    }\
    .eab-product-title {\
      font-size: 12px;\
      font-weight: 600;\
      color: #111827;\
      margin: 0 0 2px;\
      overflow: hidden;\
      text-overflow: ellipsis;\
      white-space: nowrap;\
    }\
    .eab-product-price {\
      font-size: 13px;\
      font-weight: 700;\
      color: ' + config.theme + ';\
      margin: 0;\
    }\
    .eab-product-avail {\
      font-size: 10px;\
      color: #16a34a;\
    }\
    \
    .eab-typing {\
      align-self: flex-start;\
      padding: 10px 14px;\
      background: #f3f4f6;\
      border-radius: 12px;\
      border-bottom-left-radius: 4px;\
      display: none;\
    }\
    .eab-typing.eab-show { display: block; }\
    .eab-typing-dots {\
      display: flex;\
      gap: 4px;\
    }\
    .eab-typing-dot {\
      width: 7px;\
      height: 7px;\
      background: #9ca3af;\
      border-radius: 50%;\
      animation: eabBounce 1.4s ease-in-out infinite;\
    }\
    .eab-typing-dot:nth-child(2) { animation-delay: .2s; }\
    .eab-typing-dot:nth-child(3) { animation-delay: .4s; }\
    @keyframes eabBounce {\
      0%, 60%, 100% { transform: translateY(0); }\
      30% { transform: translateY(-6px); }\
    }\
    \
    .eab-input-area {\
      padding: 12px 16px;\
      border-top: 1px solid #e5e7eb;\
      display: flex;\
      gap: 8px;\
      flex-shrink: 0;\
      background: #fff;\
    }\
    .eab-input {\
      flex: 1;\
      padding: 8px 12px;\
      border: 1px solid #d1d5db;\
      border-radius: 8px;\
      font-size: 13px;\
      font-family: inherit;\
      outline: none;\
      transition: border-color .2s;\
      min-width: 0;\
    }\
    .eab-input:focus {\
      border-color: ' + config.theme + ';\
    }\
    .eab-input:disabled {\
      background: #f9fafb;\
    }\
    .eab-send-btn {\
      width: 36px;\
      height: 36px;\
      border-radius: 8px;\
      background: ' + config.theme + ';\
      color: #fff;\
      border: none;\
      cursor: pointer;\
      display: flex;\
      align-items: center;\
      justify-content: center;\
      flex-shrink: 0;\
      transition: opacity .2s;\
    }\
    .eab-send-btn:disabled {\
      opacity: .4;\
      cursor: not-allowed;\
    }\
    .eab-send-btn svg {\
      width: 16px;\
      height: 16px;\
      fill: #fff;\
    }\
    \
    .eab-powered {\
      text-align: center;\
      padding: 6px;\
      font-size: 10px;\
      color: #9ca3af;\
      background: #fafafa;\
      flex-shrink: 0;\
    }\
    .eab-powered a {\
      color: #6b7280;\
      text-decoration: none;\
    }\
    \
    @media (max-width: 440px) {\
      #eab-widget-panel {\
        width: calc(100vw - 16px);\
        height: calc(100vh - 80px);\
        max-height: calc(100vh - 80px);\
        bottom: 8px;\
        ' + config.position + ': 8px;\
        border-radius: 12px;\
      }\
      #eab-widget-btn {\
        bottom: 16px;\
        ' + config.position + ': 16px;\
      }\
    }\
  ';
  document.head.appendChild(style);

  // ============================
  // Build DOM
  // ============================

  // Chat button
  var btn = document.createElement('button');
  btn.id = 'eab-widget-btn';
  btn.setAttribute('aria-label', 'Open chat assistant');
  btn.innerHTML = '<svg class="eab-chat-icon" viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zm0 14H5.2L4 17.2V4h16v12z"/><path d="M7 9h10v2H7zm0-3h10v2H7z"/></svg>\
    <svg class="eab-close-icon" viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>';
  document.body.appendChild(btn);

  // Chat panel
  var panel = document.createElement('div');
  panel.id = 'eab-widget-panel';
  panel.innerHTML = '\
    <div class="eab-header">\
      <div class="eab-header-icon">AI</div>\
      <div class="eab-header-text">\
        <h3>' + escapeHtml(config.title) + '</h3>\
      </div>\
    </div>\
    <div class="eab-messages" id="eab-messages"></div>\
    <div class="eab-typing" id="eab-typing">\
      <div class="eab-typing-dots">\
        <div class="eab-typing-dot"></div>\
        <div class="eab-typing-dot"></div>\
        <div class="eab-typing-dot"></div>\
      </div>\
    </div>\
    <div class="eab-input-area">\
      <input type="text" class="eab-input" id="eab-input" placeholder="' + escapeHtml(config.placeholder) + '" autocomplete="off">\
      <button class="eab-send-btn" id="eab-send" aria-label="Send message">\
        <svg viewBox="0 0 24 24"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>\
      </button>\
    </div>\
    <div class="eab-powered">Powered by <a href="https://ecomaibridge.com" target="_blank" rel="noopener">EcomAIBridge</a></div>\
  ';
  document.body.appendChild(panel);

  // References
  var messagesEl = document.getElementById('eab-messages');
  var typingEl = document.getElementById('eab-typing');
  var inputEl = document.getElementById('eab-input');
  var sendBtn = document.getElementById('eab-send');

  // ============================
  // Hydrate from localStorage (survives same-tab navigation for 60 min)
  // ============================
  var stored = loadStoredLog();
  if (stored && stored.length) {
    messageLog = stored;
    stored.forEach(function (m) {
      renderMessage(m.role, m.text, m.products);
      if (m.role === 'user') {
        conversationHistory.push({ role: 'user', content: m.text });
      } else if (m.role === 'bot') {
        conversationHistory.push({ role: 'assistant', content: m.text });
      }
    });
    if (conversationHistory.length > MAX_HISTORY * 2) {
      conversationHistory = conversationHistory.slice(-MAX_HISTORY);
    }
  } else {
    addMessage('bot', config.welcome);
  }

  // ============================
  // Event handlers
  // ============================
  btn.addEventListener('click', function () {
    isOpen = !isOpen;
    btn.classList.toggle('eab-open', isOpen);
    panel.classList.toggle('eab-open', isOpen);
    if (isOpen) {
      setTimeout(function () { inputEl.focus(); }, 100);
    }
  });

  sendBtn.addEventListener('click', sendMessage);

  inputEl.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      sendMessage();
    }
  });

  // ============================
  // Send message
  // ============================
  function sendMessage() {
    var text = inputEl.value.trim();
    if (!text || isLoading) return;

    // Add user message to UI
    addMessage('user', text);
    inputEl.value = '';

    // Add to conversation history
    conversationHistory.push({ role: 'user', content: text });

    // Show typing indicator
    isLoading = true;
    inputEl.disabled = true;
    sendBtn.disabled = true;
    typingEl.classList.add('eab-show');
    scrollToBottom();

    // Call the chat API
    fetch(chatEndpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        message: text,
        history: conversationHistory.slice(-10),
      }),
    })
      .then(function (res) {
        return res.text().then(function (txt) {
          var data = null;
          try { data = JSON.parse(txt); } catch (e) { /* non-JSON body — leave data null */ }
          return { ok: res.ok, status: res.status, data: data };
        });
      })
      .then(function (resp) {
        typingEl.classList.remove('eab-show');
        isLoading = false;
        inputEl.disabled = false;
        sendBtn.disabled = false;
        inputEl.focus();

        var data = resp.data;

        if (data && data.success && data.data) {
          var reply = data.data.reply || 'Sorry, I could not process your request.';
          var products = data.data.products || [];

          conversationHistory.push({ role: 'assistant', content: reply });
          addMessage('bot', reply, products);
        } else if (data && data.error && data.error.message) {
          // Server returned a structured error envelope (rate-limit, auth, 5xx, etc.)
          addMessage('bot', data.error.message);
        } else {
          // Non-JSON body, or no recognised envelope
          addMessage('bot', 'Something went wrong. Please try again.');
        }

        scrollToBottom();
      })
      .catch(function (err) {
        // True network failure only (offline, DNS, aborted)
        typingEl.classList.remove('eab-show');
        isLoading = false;
        inputEl.disabled = false;
        sendBtn.disabled = false;
        inputEl.focus();

        addMessage('bot', 'Network issue — please check your connection and try again.');
        scrollToBottom();
      });
  }

  // ============================
  // Add message to chat UI
  // ============================
  function addMessage(role, text, products) {
    renderMessage(role, text, products);
    messageLog.push({ role: role, text: text, products: products || null });
    saveLog();
  }

  function renderMessage(role, text, products) {
    var msgDiv = document.createElement('div');
    msgDiv.className = 'eab-msg eab-msg-' + (role === 'user' ? 'user' : 'bot');

    if (role === 'user') {
      msgDiv.textContent = text;
    } else {
      // Parse basic markdown (bold, italic, line breaks)
      msgDiv.innerHTML = formatReply(text);

      // Add product cards if available
      if (products && products.length > 0) {
        var cardsDiv = document.createElement('div');
        cardsDiv.className = 'eab-product-cards';

        products.forEach(function (p) {
          var url = p.url || '#';
          var card = document.createElement('a');
          card.className = 'eab-product-card';
          card.href = url;
          // Opens in same tab to keep customer in flow

          var imgHtml = '';
          if (p.image || (p.images && p.images[0])) {
            var imgSrc = p.image || p.images[0];
            imgHtml = '<img class="eab-product-img" src="' + escapeHtml(imgSrc) + '" alt="' + escapeHtml(p.title || '') + '" loading="lazy" onerror="this.style.display=\'none\'">';
          }

          var priceText = p.price ? (currencySymbol(p.currency) + Number(p.price).toFixed(2)) : '';
          var availText = '';
          if (p.availability === 'in_stock') availText = 'In Stock';
          else if (p.availability === 'out_of_stock') availText = 'Out of Stock';

          card.innerHTML = imgHtml + '\
            <div class="eab-product-info">\
              <p class="eab-product-title">' + escapeHtml(p.title || 'Product') + '</p>\
              <p class="eab-product-price">' + escapeHtml(priceText) + (availText ? ' <span class="eab-product-avail">' + availText + '</span>' : '') + '</p>\
            </div>';

          cardsDiv.appendChild(card);
        });

        msgDiv.appendChild(cardsDiv);
      }
    }

    messagesEl.appendChild(msgDiv);
    scrollToBottom();
  }

  // ============================
  // Format LLM reply (basic markdown)
  // ============================
  function formatReply(text) {
    // Escape HTML first
    text = escapeHtml(text);

    // Bold: **text**
    text = text.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');

    // Italic: *text*
    text = text.replace(/\*(.+?)\*/g, '<em>$1</em>');

    // Line breaks
    text = text.replace(/\n/g, '<br>');

    // Bullet points: lines starting with - or *
    text = text.replace(/(?:^|<br>)[\-\*]\s+(.+?)(?=<br>|$)/g, function (match, content) {
      return '<br>&bull; ' + content;
    });

    return text;
  }

  function scrollToBottom() {
    setTimeout(function () {
      messagesEl.scrollTop = messagesEl.scrollHeight;
    }, 50);
  }

  } // end buildWidget

})();
