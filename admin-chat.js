// FILE LOCATION: bloomshop/assets/js/admin-chat.js
// Admin inbox: customer search, live list + open chat (polling), three-dots chat menu
// (search conversation, mute, block, delete). No WebSockets.
(() => {
  'use strict';

  const root = document.getElementById('inbox');
  if (!root) return;

  const $ = (id) => document.getElementById(id);
  const itemsEl = $('inboxItems'), convSearch = $('convSearch');
  const box = $('chatMessages');                        // null when no conversation is selected
  const form = $('chatForm'), input = $('chatInput'), sendBtn = $('chatSend'), status = $('chatStatus');
  const navBadge = $('navInboxBadge');
  // three-dots menu + in-chat search
  const menuBtn = $('chatMenuBtn'), menu = $('chatMenu');
  const menuSearch = $('menuSearch'), menuMute = $('menuMute'), menuBlock = $('menuBlock'), menuDelete = $('menuDelete');
  const blockedBanner = $('blockedBanner');
  const csBar = $('chatSearch'), csInput = $('chatSearchInput'), csCount = $('chatSearchCount');

  const cfg = {
    api: root.dataset.api,
    csrf: root.dataset.csrf,
    pollMs: parseInt(root.dataset.poll, 10) || 2500,
    loginUrl: root.dataset.loginUrl,
  };
  const selectedId = parseInt(root.dataset.selectedId, 10) || 0;
  let lastId = parseInt(root.dataset.lastId, 10) || 0;
  let lastProductId = parseInt(root.dataset.lastProduct, 10) || 0;   // product of the last card shown
  let muted = root.dataset.muted === '1';
  let blocked = root.dataset.blocked === '1';
  const seen = new Set(box ? [...box.querySelectorAll('[data-id]')].map(n => Number(n.dataset.id)) : []);
  const baseTitle = document.title;
  let lastConvs = [], lastListSig = '', sending = false, ticking = false, timer = null;

  /* ---------- small helpers ---------- */
  const nearBottom = () => box.scrollHeight - box.scrollTop - box.clientHeight < 80;
  const scrollBottom = () => { if (box) box.scrollTop = box.scrollHeight; };
  function setStatus(t, isError = false) { if (!status) return; status.textContent = t; status.classList.toggle('error', isError); }
  function el(tag, cls, text) {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;       // textContent = safe against HTML injection
    return n;
  }
  const goLogin = () => { location.href = cfg.loginUrl; };

  /* ---------- LEFT PANEL: conversation list + customer search ---------- */
  // Search by customer name, email or the latest product (client-side, over the whole polled list)
  function visibleConvs() {
    const q = convSearch ? convSearch.value.trim().toLocaleLowerCase() : '';
    if (!q) return lastConvs;
    return lastConvs.filter(c => [c.customer, c.email, c.product].some(v => String(v || '').toLocaleLowerCase().includes(q)));
  }

  function renderList() {
    const q = convSearch ? convSearch.value.trim() : '';
    const convs = visibleConvs();
    const scroller = itemsEl.parentElement;
    const keepScroll = scroller.scrollTop;
    itemsEl.textContent = '';
    if (!convs.length) {
      itemsEl.appendChild(el('p', 'muted inbox-none', q ? `No customers match “${q}”.` : 'No conversations yet.'));
    }

    convs.forEach(c => {
      // The chat that is open on screen and being watched is never "unread"
      const unread = (c.id === selectedId && !document.hidden) ? 0 : c.unread;

      const a = el('a', 'inbox-item' + (c.id === selectedId ? ' active' : '') + (unread > 0 ? ' unread' : ''));
      a.href = `inbox.php?id=${c.id}`;

      let av;
      if (c.avatar) { av = document.createElement('img'); av.className = 'avatar'; av.src = c.avatar; av.alt = ''; }
      else av = el('div', 'avatar', (Array.from(c.customer)[0] || '?').toUpperCase());

      const main = el('div', 'inbox-item-main');
      const top = el('div', 'inbox-item-top');
      const nameWrap = el('span', 'name-wrap');
      nameWrap.appendChild(el('strong', 'name', c.customer));
      if (c.muted) { const m = el('span', 'mute-icon', '🔕'); m.title = 'Muted'; nameWrap.appendChild(m); }
      top.append(nameWrap, el('span', 'time', c.time));
      const bottom = el('div', 'inbox-item-bottom');
      bottom.append(el('span', 'preview', c.preview));
      if (unread > 0) bottom.append(el('span', 'unread-badge' + (c.muted ? ' muted' : ''), String(unread)));
      main.append(top, el('div', 'inbox-item-product', c.product), bottom);

      a.append(av, main);
      itemsEl.appendChild(a);
    });
    scroller.scrollTop = keepScroll;
  }

  function updateTotals(total) {
    if (navBadge) { navBadge.textContent = total; navBadge.hidden = total <= 0; }
    document.title = (total > 0 ? `(${total}) ` : '') + baseTitle;
  }

  async function pollList() {
    try {
      const res = await fetch(`${cfg.api}/get_conversations.php`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (res.status === 401) return goLogin();
      if (!res.ok) return;
      const data = await res.json();
      lastConvs = data.conversations;
      // Re-draw only when something changed (keeps hover/click smooth)
      const sig = JSON.stringify(lastConvs) + '|' + document.hidden;
      if (sig !== lastListSig) { lastListSig = sig; renderList(); }
      updateTotals(data.total_unread);
    } catch (_) { /* next tick will retry */ }
  }

  if (convSearch) {
    convSearch.addEventListener('input', renderList);
    convSearch.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') { convSearch.value = ''; renderList(); }
    });
  }

  /* ---------- RIGHT PANEL: open chat ---------- */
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
    if (seen.has(m.id)) return;
    seen.add(m.id);
    lastId = Math.max(lastId, m.id);

    if (m.product && m.product.id !== lastProductId) {   // customer switched to another product
      renderCard(m.product, m.mine);
      lastProductId = m.product.id;
    }

    const wrap = el('div', 'msg ' + (m.mine ? 'mine' : 'theirs'));
    wrap.dataset.id = m.id;
    wrap.append(el('div', 'bubble', m.body), el('span', 'time', m.time));
    box.appendChild(wrap);
  }

  function addMessages(list, forceScroll) {
    const stick = forceScroll || nearBottom();
    list.forEach(renderMessage);
    if (searchActive()) runSearch(false);                // keep highlights in sync with new messages
    if (stick) scrollBottom();
  }

  async function pollMessages() {
    if (!selectedId) return;
    try {
      // While the tab is hidden use peek=1: show the message but do NOT mark it read
      const url = `${cfg.api}/get_messages.php?conversation_id=${selectedId}&after_id=${lastId}` + (document.hidden ? '&peek=1' : '');
      const res = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (res.status === 401) return goLogin();
      if (res.status === 404) { location.href = 'inbox.php'; return; }   // this chat was deleted
      if (res.ok) {
        const data = await res.json();
        if (data.messages.length) addMessages(data.messages, false);
        if (!sending) setStatus('');
      } else {
        setStatus('Connection problem, retrying…', true);
      }
    } catch (_) {
      setStatus('You seem to be offline. Retrying…', true);
    }
  }

  // Tab became visible again: everything shown so far has now really been seen
  async function markSeen() {
    if (!selectedId || !lastId) return;
    const fd = new FormData();
    fd.append('csrf', cfg.csrf);
    fd.append('conversation_id', selectedId);
    fd.append('up_to_id', lastId);
    try {
      await fetch(`${cfg.api}/mark_read.php`, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': cfg.csrf } });
    } catch (_) { /* ignore */ }
  }

  /* ---------- polling loop (one chain; next round starts after the previous one ends) ---------- */
  async function tick() {
    if (ticking) return;
    ticking = true;
    try {
      await pollMessages();   // first: marks new customer messages as read
      await pollList();       // then: list/badges, so the open chat doesn't flash an unread badge
    } finally {
      ticking = false;
      clearTimeout(timer);
      timer = setTimeout(tick, document.hidden ? 10000 : cfg.pollMs);
    }
  }

  document.addEventListener('visibilitychange', async () => {
    if (!document.hidden) { await markSeen(); lastListSig = ''; tick(); }
  });

  /* ---------- sending a reply ---------- */
  function autoGrow() {
    if (!input) return;
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 120) + 'px';
    input.style.overflowY = input.scrollHeight > 120 ? 'auto' : 'hidden';
  }

  if (form) {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const body = input.value.trim();
      if (!body || sending || blocked) return;

      sending = true; sendBtn.disabled = true; setStatus('');
      const fd = new FormData();
      fd.append('csrf', cfg.csrf);
      fd.append('body', body);
      fd.append('conversation_id', selectedId);

      try {
        const res = await fetch(`${cfg.api}/send_message.php`, {
          method: 'POST', body: fd, credentials: 'same-origin',
          headers: { 'X-CSRF-Token': cfg.csrf, Accept: 'application/json' },
        });
        let data = {};
        try { data = await res.json(); } catch (_) { /* non-JSON */ }

        if (res.status === 401) return goLogin();
        if (!res.ok || !data.ok) {
          setStatus(data.error || 'Could not send. Please try again.', true);
        } else {
          input.value = ''; autoGrow();
          addMessages([data.message], true);
          lastListSig = ''; pollList();          // move this chat to the top of the list right away
        }
      } catch (_) {
        setStatus('Network error. Your reply was not sent.', true);
      } finally {
        sending = false; sendBtn.disabled = blocked; input.focus();
      }
    });

    input.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
        e.preventDefault();
        form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true }));
      }
    });
    input.addEventListener('input', autoGrow);
  }

  /* ---------- three-dots menu ---------- */
  function setupDropdown(btn, dd) {
    const items = () => [...dd.querySelectorAll('[role^="menuitem"]')];
    const close = (refocus = false) => { dd.hidden = true; btn.setAttribute('aria-expanded', 'false'); if (refocus) btn.focus(); };
    const open = (focusFirst = false) => { dd.hidden = false; btn.setAttribute('aria-expanded', 'true'); if (focusFirst) items()[0].focus(); };
    btn.addEventListener('click', () => (dd.hidden ? open() : close()));
    btn.addEventListener('keydown', (e) => { if (e.key === 'ArrowDown') { e.preventDefault(); open(true); } });
    document.addEventListener('click', (e) => { if (!dd.hidden && !dd.contains(e.target) && !btn.contains(e.target)) close(); });
    document.addEventListener('keydown', (e) => {
      if (dd.hidden) return;
      if (e.key === 'Escape') { close(true); return; }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        const list = items(), i = list.indexOf(document.activeElement);
        list[e.key === 'ArrowDown' ? (i + 1) % list.length : (i - 1 + list.length) % list.length].focus();
      }
    });
    return { close };
  }

  // One request to api/chat_action.php (admin only, CSRF protected)
  async function chatAction(action) {
    const fd = new FormData();
    fd.append('csrf', cfg.csrf);
    fd.append('conversation_id', selectedId);
    fd.append('action', action);
    try {
      const res = await fetch(`${cfg.api}/chat_action.php`, {
        method: 'POST', body: fd, credentials: 'same-origin',
        headers: { 'X-CSRF-Token': cfg.csrf, Accept: 'application/json' },
      });
      let data = {};
      try { data = await res.json(); } catch (_) { /* non-JSON */ }
      if (res.status === 401) { goLogin(); return null; }
      if (!res.ok || !data.ok) { setStatus(data.error || 'That did not work. Please try again.', true); return null; }
      return data;
    } catch (_) {
      setStatus('Network error. Please try again.', true);
      return null;
    }
  }

  function updateChatUI() {
    if (menuMute) menuMute.querySelector('.label').textContent = muted ? 'Unmute chat' : 'Mute chat';
    if (menuBlock) menuBlock.querySelector('.label').textContent = blocked ? 'Unblock' : 'Block';
    if (blockedBanner) blockedBanner.hidden = !blocked;
    if (input) input.disabled = blocked;
    if (sendBtn) sendBtn.disabled = blocked || sending;
  }

  /* ---------- search inside the conversation ---------- */
  let hits = [], cur = -1;
  const searchActive = () => !!csBar && !csBar.hidden && csInput.value.trim() !== '';

  function clearHighlights() {
    box.querySelectorAll('.bubble').forEach(b => { if (b.querySelector('mark')) b.textContent = b.textContent; });
    hits = []; cur = -1;
  }

  function goTo(i) {
    if (!hits.length) return;
    hits.forEach(h => h.classList.remove('current'));
    cur = (i + hits.length) % hits.length;
    const hit = hits[cur];
    hit.classList.add('current');
    // scroll only the message area (not the whole page) so the hit sits in the middle
    box.scrollTop += (hit.getBoundingClientRect().top - box.getBoundingClientRect().top) - box.clientHeight / 2;
    csCount.textContent = `${cur + 1} of ${hits.length}`;
  }

  function runSearch(jump = true) {
    const prev = cur;
    clearHighlights();
    const q = csInput.value.trim();
    if (!q) { csCount.textContent = ''; return; }

    const re = new RegExp(q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'gi');   // plain-text search, not a pattern
    box.querySelectorAll('.bubble').forEach(b => {
      const text = b.textContent;
      let m, last = 0, frag = null;
      re.lastIndex = 0;
      while ((m = re.exec(text)) !== null) {
        if (!m[0].length) { re.lastIndex++; continue; }
        frag = frag || document.createDocumentFragment();
        if (m.index > last) frag.append(text.slice(last, m.index));
        const mk = document.createElement('mark');
        mk.className = 'search-hit';
        mk.textContent = m[0];
        frag.append(mk);
        hits.push(mk);
        last = m.index + m[0].length;
      }
      if (frag) { if (last < text.length) frag.append(text.slice(last)); b.textContent = ''; b.append(frag); }
    });

    if (!hits.length) { csCount.textContent = 'No results'; return; }
    goTo(jump ? hits.length - 1 : Math.min(Math.max(prev, 0), hits.length - 1));   // start at the newest match
  }

  function openSearch() { csBar.hidden = false; csInput.focus(); csInput.select(); if (csInput.value) runSearch(); }
  function closeSearch() { csBar.hidden = true; csInput.value = ''; csCount.textContent = ''; clearHighlights(); }

  /* ---------- wire up the menu ---------- */
  if (menuBtn && menu && box) {
    const ctl = setupDropdown(menuBtn, menu);

    menuSearch.addEventListener('click', () => { ctl.close(); openSearch(); });

    menuMute.addEventListener('click', async () => {
      ctl.close();
      const data = await chatAction(muted ? 'unmute' : 'mute');
      if (!data) return;
      muted = !muted; updateChatUI();
      setStatus(muted ? 'Chat muted. New messages here no longer count toward your unread badge.' : 'Chat unmuted.');
      lastListSig = ''; pollList();
    });

    menuBlock.addEventListener('click', async () => {
      ctl.close();
      if (!blocked && !confirm('Block this customer? They will not be able to send messages, and you will not be able to reply until you unblock them.')) return;
      const data = await chatAction(blocked ? 'unblock' : 'block');
      if (!data) return;
      blocked = !blocked; updateChatUI();
      setStatus(blocked ? 'Customer blocked.' : 'Customer unblocked.');
    });

    menuDelete.addEventListener('click', async () => {
      ctl.close();
      if (!confirm('Delete this chat and ALL of its messages? This cannot be undone.')) return;
      const data = await chatAction('delete');
      if (data) location.href = 'inbox.php';
    });

    $('chatSearchPrev').addEventListener('click', () => goTo(cur - 1));
    $('chatSearchNext').addEventListener('click', () => goTo(cur + 1));
    $('chatSearchClose').addEventListener('click', closeSearch);
    csInput.addEventListener('input', () => runSearch(true));
    csInput.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') { e.preventDefault(); goTo(e.shiftKey ? cur - 1 : cur + 1); }
      else if (e.key === 'Escape') { closeSearch(); }
    });
  }

  /* ---------- start ---------- */
  if (box) { scrollBottom(); autoGrow(); updateChatUI(); }
  pollList();                                   // load the full list once so customer search works right away
  timer = setTimeout(tick, cfg.pollMs);
})();
