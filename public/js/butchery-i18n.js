// Translation for the web page. Loads before the other scripts.
//
// The dictionary (window.BUTCHERY.i18n) is lang/<locale>.json, the same file the server and the
// Android app use, keyed by the English text. English needs no dictionary.
//
// - __('Only :qty kg left', {qty: 5}) translates text the scripts build from pieces (same
//   :placeholders as Laravel's __()).
// - Fixed text (labels, buttons, headings, table headers, options, placeholders) is translated
//   as it appears on the page, so the page's HTML and most of the script need no changes.
(function () {
  const B = window.BUTCHERY || {}, D = B.i18n || {}, on = Object.keys(D).length > 0;
  const has = k => Object.prototype.hasOwnProperty.call(D, k);

  // Named __ like Laravel's helper: the page scripts use t as a local variable name.
  window.__ = function (s, p) {
    let r = on && has(s) ? D[s] : s;
    if (p) for (const k of Object.keys(p).sort((a, b) => b.length - a.length)) r = r.split(':' + k).join(p[k]);
    return r;
  };
  document.documentElement.lang = B.locale || 'en';

  // Language picker in the side menu: saved on the person's account, then the page reloads in it.
  document.addEventListener('DOMContentLoaded', () => {
    const sel = document.getElementById('langsel');
    if (!sel) return;
    sel.onchange = async () => {
      sel.disabled = true;
      try {
        const r = await fetch('/api/me/locale', {
          method: 'PUT', credentials: 'same-origin',
          headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': B.csrf},
          body: JSON.stringify({locale: sel.value}),
        });
        if (r.ok) { location.reload(); return; }
      } catch (e) {}
      sel.disabled = false;
      sel.value = B.locale || 'en';
    };
  });

  if (!on) return;
  const SKIP = {SCRIPT: 1, STYLE: 1, TEXTAREA: 1};
  const ATTRS = ['placeholder', 'title', 'aria-label'];
  // Whole text only (spaces around it kept): user data that merely contains a word is left alone.
  const tr = s => { const k = s.trim(); return k && has(k) ? s.replace(k, D[k]) : null; };
  function walk(n) {
    if (n.nodeType === 3) {
      const p = n.parentNode;
      if (!p || SKIP[p.nodeName] || (p.closest && p.closest('[data-no-i18n]'))) return;
      const v = tr(n.nodeValue);
      if (v !== null && v !== n.nodeValue) {
        // An <option> without a value attribute uses its text as its value: keep the English
        // value (what gets saved, e.g. "Carcass", "Cash") before showing the translated text.
        if (p.nodeName === 'OPTION' && !p.hasAttribute('value')) p.setAttribute('value', p.textContent);
        n.nodeValue = v;
      }
      return;
    }
    if (n.nodeType !== 1 || SKIP[n.nodeName] || n.hasAttribute('data-no-i18n')) return;
    for (const a of ATTRS) if (n.hasAttribute(a)) { const v = tr(n.getAttribute(a)); if (v !== null) n.setAttribute(a, v); }
    for (const c of n.childNodes) walk(c);
  }
  const start = () => {
    walk(document.body);
    new MutationObserver(ms => {
      for (const m of ms) {
        if (m.type === 'childList') m.addedNodes.forEach(walk);
        else walk(m.target);
      }
    }).observe(document.body, {subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ATTRS});
  };
  if (document.body) start(); else document.addEventListener('DOMContentLoaded', start);
})();
