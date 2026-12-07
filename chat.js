// FILE LOCATION: bloomshop/assets/js/chat.js
// Customer chat: ONE conversation per customer. Sends with fetch(), polls for new messages (no WebSockets).
// A product card is drawn in the timeline whenever the product being discussed changes.
(() => {
  'use strict';

  const root = document.getElementById('chat');
  if (!root) return;

  const box     = document.getElementById('chatMessages');
  const form    = document.getElementById('chatForm');
  const input   = document.getElementById('chatInput');
  const sendBtn = document.getElementById('chatSend');
  const status  = document.getElementById('chatStatus');
  const pending = document.getElementById('chatPending');          // "Asking about [product]" (may be absent)
  const pendingX = document.getElementById('pendingDismiss');

  const cfg = {
    api: root.dataset.api,
    csrf: root.dataset.csrf,
    productId: parseInt(root.dataset.productId, 10) || 0,          // product to attach to the NEXT message (0 = none)
    pollMs: parseInt(root.dataset.poll, 10) || 2500,
    loginUrl: root.dataset.loginUrl,
  };

  let conversationId = parseInt(root.dataset.conversationId, 10) || 0;   // 0 until the first message is sent
  let lastId = parseInt(root.dataset.lastId, 10) || 0;
  let lastProductId = parseInt(root.dataset.lastProduct, 10) || 0;       // product of the last card shown
  const seen = new Set([...box.querySelectorAll('[data-id]')].map(n => Number(n.dataset.id)));
  let sending = false, polling = false, pollTimer = null;

  /* ---------- helpers ---------- */
  const nearBottom = () => box.scrollHeight - box.scrollTop - box.clientHeight < 80;
  const scrollBottom = () => { box.scrollTop = box.scrollHeight; };
  function setStatus(text, isError = false) { status.textContent = text; status.classList.toggle('error', isError); }
  function el(tag, cls, text) {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;       // textContent: never interpreted as HTML
    return n;
  }

  // Product card shown inside the conversation
  function renderCard(p, mine) {
    const wrap = el('div', 'msg card-msg ' + (mine ? 'mine' : 'theirs'));
    const a = el('a', 'chat-product');
    a.href = p.url; a.target = '_blank'; a.rel = 'noopener';
    let thumb;
    if (p.image) { thumb = document.createElement('img'); thumb.className = 'thumb'; thumb.src = p.image; thumb.alt = ''; }
    else thumb = el('div', 'thumb img-placeholder', '🌸');
    const info = el('span', 'chat-product-info');
    info.append(el('strong', '', p.name), el('span', 'price', p.price));
    a.append(thumb, info);
    wrap.appendChild(a);
    box.appendChild(wrap);
  }

  function renderMessage(m) {
    if (seen.has(m.id)) return;                 // already shown (e.g. arrived by send AND poll)
    seen.add(m.id);
    lastId = Math.max(lastId, m.id);

    const empty = box.querySelector('.chat-empty');
    if (empty) empty.remove();

    // New product? Draw its card first, on the sender's side
    if (m.product && m.product.id !== lastProductId) {
      renderCard(m.product, m.mine);
      lastProductId = m.product.id;
    }

    const wrap = el('div', 'msg ' + (m.mine ? 'mine' : 'theirs'));
    wrap.dataset.id = m.id;
    wrap.append(el('div', 'bubble', m.body), el('span', 'time', m.time));
    box.appendChild(wrap);
  }

  // Auto-scroll only if the user is already at the bottom (or just sent something)
  function addMessages(list, forceScroll) {
    const stick = forceScroll || nearBottom();
    list.forEach(renderMessage);
    if (stick) scrollBottom();
  }

  function autoGrow() {
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 120) + 'px';
    input.style.overflowY = input.scrollHeight > 120 ? 'auto' : 'hidden';
  }

  // The URL had ?product_id=...; once it's used or dismissed, drop it so a reload doesn't bring it back
  function clearPending() {
    cfg.productId = 0;
    if (pending) pending.remove();
    if (location.search) history.replaceState(null, '', 'chat.php');
  }
  if (pendingX) pendingX.addEventListener('click', clearPending);

  /* ---------- polling ---------- */
  // setTimeout chain instead of setInterval: the next request starts only after the last one finished.
  async function poll() {
    if (polling) return;
    polling = true;
    try {
      if (conversationId) {
        const url = `${cfg.api}/get_messages.php?conversation_id=${conversationId}&after_id=${lastId}`;
        const res = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (res.status === 401) { location.href = cfg.loginUrl; return; }
        if (res.status === 404) {                       // the conversation no longer exists (deleted by the seller)
          conversationId = 0; lastId = 0; lastProductId = 0; seen.clear();
          box.textContent = '';
          box.appendChild(el('p', 'chat-empty muted', 'This conversation was cleared. Say hello 👋 to start a new one.'));
          return;
        }
        if (res.ok) {
          const data = await res.json();
          if (data.messages && data.messages.length) addMessages(data.messages, false);
          if (!sending) setStatus('');
        } else {
          setStatus('Connection problem, retrying…', true);
        }
      }
    } catch (err) {
      setStatus('You seem to be offline. Retrying…', true);
    } finally {
      polling = false;
      clearTimeout(pollTimer);
      pollTimer = setTimeout(poll, document.hidden ? 10000 : cfg.pollMs);   // slow down in background tabs
    }
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });

  /* ---------- sending ---------- */
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const body = input.value.trim();
    if (!body || sending) return;

    sending = true;
    sendBtn.disabled = true;
    setStatus('');

    const fd = new FormData();
    fd.append('csrf', cfg.csrf);
    fd.append('body', body);
    if (cfg.productId) fd.append('product_id', cfg.productId);   // attaches the product card to this message

    try {
      const res = await fetch(`${cfg.api}/send_message.php`, {
        method: 'POST', body: fd, credentials: 'same-origin',
        headers: { 'X-CSRF-Token': cfg.csrf, Accept: 'application/json' },
      });
      let data = {};
      try { data = await res.json(); } catch (_) { /* non-JSON error page */ }

      if (res.status === 401) { location.href = cfg.loginUrl; return; }
      if (!res.ok || !data.ok) {
        setStatus(data.error || 'Could not send your message. Please try again.', true);
      } else {
        conversationId = data.conversation_id;
        input.value = '';
        autoGrow();
        addMessages([data.message], true);
        if (cfg.productId) clearPending();       // the product card is part of the chat now
      }
    } catch (err) {
      setStatus('Network error. Your message was not sent.', true);
    } finally {
      sending = false;
      sendBtn.disabled = false;
      input.focus();
    }
  });

  // Enter sends, Shift+Enter makes a new line
  input.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
      e.preventDefault();
      form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true }));
    }
  });
  input.addEventListener('input', autoGrow);

  /* ---------- start ---------- */
  autoGrow();
  scrollBottom();
  pollTimer = setTimeout(poll, cfg.pollMs);
})();
