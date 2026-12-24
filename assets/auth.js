/*
 * auth.js - optional helpers for the account pages drawn by auth_page() in app/views/render.php:
 * show / hide password, Caps Lock hint, messages next to the fields, password strength and checklist.
 * Every sentence comes from the page (data-* attributes written by auth_input()), so this file has no
 * language of its own and the forms work the same without it.
 *
 * Nothing here replaces a server check. A form is held back only where the browser's own validation
 * (required, type=email, minlength) already holds it back, or where the server is certain to refuse it:
 * a new password under 8 characters, or two passwords that differ. The busy state of the submit button
 * and the double-submit guard come from app.js (aria-busy + disabled, restored on pageshow).
 */
(function () {
  'use strict';
  var doc = document;
  var all = function (sel, root) { return Array.prototype.slice.call((root || doc).querySelectorAll(sel)); };
  var chars = function (s) { return Array.from ? Array.from(s).length : s.length; }; // code points, like mb_strlen() on the server
  var byId = function (id) { return id ? doc.getElementById(id) : null; };

  /* ---------- show / hide password ---------- */
  function reveal(btn, input, show) {
    var from = null, to = null;
    try { from = input.selectionStart; to = input.selectionEnd; } catch (e) {}
    input.type = show ? 'text' : 'password';
    try { if (doc.activeElement === input && from !== null) input.setSelectionRange(from, to); } catch (e) {}
    btn.classList.toggle('is-on', show);
    var label = btn.getAttribute(show ? 'data-hide' : 'data-show');
    btn.setAttribute('aria-label', label); btn.title = label;
  }
  all('.auth-eye').forEach(function (btn) {
    var input = byId(btn.getAttribute('aria-controls'));
    if (!input) return;
    btn.hidden = false;
    btn.addEventListener('mousedown', function (e) { e.preventDefault(); }); // a click leaves the caret in the field
    btn.addEventListener('click', function () { reveal(btn, input, input.type === 'password'); });
  });

  /* ---------- Caps Lock hint ---------- */
  all('.auth-caps').forEach(function (hint) {
    var input = hint.parentNode.querySelector('.auth-input');
    if (!input) return;
    var look = function (e) { if (e.getModifierState) hint.hidden = !e.getModifierState('CapsLock'); };
    input.addEventListener('keydown', look); input.addEventListener('keyup', look); input.addEventListener('mousedown', look);
    input.addEventListener('blur', function () { hint.hidden = true; });
  });

  /* ---------- messages next to the fields ---------- */
  function say(input, text, kind) { // kind: 'error' or 'ok'; empty text clears the line
    var line = byId(input.id + '-msg');
    if (!line) return;
    if (!text) { if (!line.hidden) { line.hidden = true; line.textContent = ''; line.className = 'auth-msg'; line.removeAttribute('role'); } return; }
    if (!line.hidden && line.textContent === text) return;
    line.className = 'auth-msg is-' + kind;
    line.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    line.hidden = false; line.textContent = text;
  }
  function problem(input) { // what holds the field back, in the page's words
    var v = input.validity;
    if (v.valid) return '';
    if (v.valueMissing) return input.getAttribute('data-msg-required') || input.validationMessage;
    if (v.typeMismatch) return input.getAttribute('data-msg-type') || input.validationMessage;
    if (v.tooShort) return input.getAttribute('data-msg-short') || input.validationMessage;
    return input.validationMessage; // set below with setCustomValidity()
  }
  function strength(p, min) { // a rough estimate only: the real decision is the server's
    var n = chars(p);
    if (!n) return 0;
    if (n < min || /^(.)\1+$/.test(p) || /^(1234|abcd|qwer|pass)/i.test(p)) return 1;
    var kinds = (/[a-z]/.test(p) ? 1 : 0) + (/[A-Z]/.test(p) ? 1 : 0) + (/\d/.test(p) ? 1 : 0) + (/[^A-Za-z0-9]/.test(p) ? 1 : 0);
    if ((n >= 12 && kinds >= 3) || (n >= 16 && kinds >= 2) || n >= 20) return 4;
    if ((n >= 10 && kinds >= 3) || (n >= 12 && kinds >= 2) || n >= 16) return 3;
    if (kinds >= 2 || n >= 12) return 2;
    return 1;
  }

  /* A message that appears under a field pushes down what is below it. Leaving a field by pressing a button
     fires blur between the press and the release: if the message appeared right then, the button would slide
     from under the pointer and the click would be lost. So while a press is in progress the update waits. */
  var pressing = false, waiting = [], guard = 0;
  function settle() { clearTimeout(guard); pressing = false; var run = waiting; waiting = []; run.forEach(function (fn) { fn(); }); }
  function whenIdle(fn) { if (!pressing) fn(); else if (waiting.indexOf(fn) < 0) waiting.push(fn); }
  doc.addEventListener('mousedown', function () { pressing = true; clearTimeout(guard); guard = setTimeout(settle, 1500); }, true);
  doc.addEventListener('mouseup', function () { setTimeout(settle, 0); }, true); // after the click that follows the release
  window.addEventListener('blur', settle);

  all('.auth-body form').forEach(function (form) {
    var inputs = all('.auth-input', form);
    if (!inputs.length) return;
    var touched = function (i) { return i.getAttribute('data-touched') === '1'; };

    // the two rules the server is certain to enforce, mirrored exactly (same count, same comparison)
    function sync() {
      inputs.forEach(function (i) {
        var min = parseInt(i.getAttribute('data-min'), 10), other = byId(i.getAttribute('data-match'));
        if (min) i.setCustomValidity(i.value !== '' && chars(i.value) < min ? (i.getAttribute('data-msg-short') || ' ') : '');
        if (other) i.setCustomValidity(i.value !== other.value ? (i.getAttribute('data-msg-mismatch') || ' ') : '');
      });
    }
    function paint(i) {
      var field = i.closest('.auth-field'), bad = problem(i), seen = touched(i);
      var min = parseInt(i.getAttribute('data-min'), 10), other = byId(i.getAttribute('data-match'));
      if (min && field) { // new password: tick the server rule as it is met; the meter is only an estimate
        var rule = field.querySelector('.auth-rule[data-rule=len]'), meter = field.querySelector('.auth-meter');
        if (rule) rule.classList.toggle('is-ok', chars(i.value) >= min);
        if (meter) {
          var level = strength(i.value, min), text = meter.querySelector('.auth-meter-text');
          var label = level ? meter.getAttribute('data-l' + level) : (text && text.getAttribute('data-l0'));
          meter.setAttribute('data-level', level);
          if (text && label && text.textContent !== label) text.textContent = label;
        }
      }
      if (other) { // confirm password: quiet while a correct beginning is being typed, clear as soon as it matches
        if (i.value !== '' && i.value === other.value) { i.removeAttribute('aria-invalid'); say(i, i.getAttribute('data-msg-match'), 'ok'); return; }
        if (!seen && (i.value === '' || other.value.indexOf(i.value) === 0)) { i.removeAttribute('aria-invalid'); say(i, ''); return; }
        i.setAttribute('aria-invalid', 'true'); say(i, bad, 'error'); return;
      }
      if (bad && seen) { i.setAttribute('aria-invalid', 'true'); say(i, bad, 'error'); }
      else { i.removeAttribute('aria-invalid'); say(i, ''); }
    }
    function refresh() { sync(); inputs.forEach(paint); }

    form.addEventListener('input', refresh);
    form.addEventListener('change', function () { whenIdle(refresh); });
    form.addEventListener('focusout', function (e) {
      var i = e.target;
      if (inputs.indexOf(i) < 0) return;
      if (i.value !== '') i.setAttribute('data-touched', '1'); // an empty field is not nagged before the first try to send
      whenIdle(refresh);
    });
    // values filled in without typing (password managers) are checked before the browser validates
    form.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('button:not([type=button])')) sync(); }, true);
    var first = true;
    form.addEventListener('invalid', function (e) { // fired by the browser on every field it refuses
      var i = e.target;
      if (inputs.indexOf(i) < 0) return;
      e.preventDefault(); // the message goes next to the field instead of the browser's bubble
      i.setAttribute('data-touched', '1'); paint(i);
      if (first) { first = false; i.focus(); setTimeout(function () { first = true; }, 0); }
    }, true);
    form.addEventListener('submit', function () { // never send or store a revealed password as plain text input
      all('.auth-eye.is-on', form).forEach(function (btn) { var i = byId(btn.getAttribute('aria-controls')); if (i) reveal(btn, i, false); });
    });
    window.addEventListener('pageshow', refresh); // back button: the browser may bring typed values back
    refresh();
  });

  /* ---------- start in the first field that still needs typing (mouse / keyboard devices) ---------- */
  var fine = window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;
  if (fine && (!doc.activeElement || doc.activeElement === doc.body)) {
    var start = all('.auth-body form .auth-input').filter(function (i) { return i.value === ''; })[0];
    if (start) { try { start.focus({ preventScroll: true }); } catch (e) { start.focus(); } }
  }
})();
