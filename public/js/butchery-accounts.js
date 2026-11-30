/*
 * Butchery log: staff accounts (administrators only), on the Users page.
 * Adds what the Claude version did not need: creating sign-ins, setting
 * passwords and switching accounts off. Uses the app's own helpers
 * (st, allRoles, mkb, esc, say, usrTab) from butchery-app.js.
 */
(function () {
  "use strict";
  var api = window.butcheryApi;
  var pwFor = null;

  function msg(id, t, warn) { var e = $("#" + id); e.textContent = t; e.className = "msg" + (warn ? " warn" : ""); }

  function errText(e) { return (e && e.message) || "Could not save. Try again."; }

  function renderAccounts() {
    var el = $("#acclist");
    if (!el || !st.admin || $("#usr").hidden) return;
    api("GET", "/api/users").then(function (list) {
      el.innerHTML = "";
      if (!list || !list.length) { el.innerHTML = '<div class="msg">No accounts yet.</div>'; return; }
      var t = document.createElement("table");
      t.innerHTML = "<tr><th>Name</th><th>Email</th><th>Access</th><th></th></tr>";
      list.forEach(function (u) {
        var tr = document.createElement("tr"), a = document.createElement("td"), b = document.createElement("td"),
          c = document.createElement("td"), d = document.createElement("td");
        a.textContent = u.id === st.meId ? __(":name (you)", {name: u.name}) : u.name;
        b.textContent = u.email;
        c.textContent = u.admin ? "Administrator" : (u.active ? "Active" : "Switched off");
        d.style.cssText = "display:flex;gap:6px";
        d.append(mkb("Set password", function () { openPw(u); }));
        if (!u.admin && u.id !== st.meId) {
          d.append(mkb(u.active ? "Switch off" : "Switch on", function () {
            api("POST", "/api/users/" + u.id + "/active", { active: !u.active })
              .then(function () { say(u.active ? "Account switched off." : "Account switched on."); renderAccounts(); },
                function (e) { say(errText(e), 1); });
          }));
        }
        tr.append(a, b, c, d); t.append(tr);
      });
      el.append(t);
    }, function () { el.innerHTML = '<div class="msg warn">Could not load the accounts.</div>'; });
  }

  function openPw(u) {
    pwFor = u.id;
    $("#pwttl").textContent = __("Set a new password for :name", {name: u.name});
    $("#pwnew").value = ""; msg("pwstat", "");
    $("#pwdlg").showModal(); $("#pwnew").focus();
  }

  $("#closePw").onclick = function () { $("#pwdlg").close(); };
  $("#savePw").onclick = function (e) {
    var p = $("#pwnew").value;
    if (p.length < 8) return msg("pwstat", "The password must be at least 8 characters.", 1);
    e.target.disabled = true;
    api("POST", "/api/users/" + pwFor + "/password", { password: p }).then(function () {
      $("#pwdlg").close(); say("Password changed.");
    }, function (er) { msg("pwstat", errText(er), 1); }).then(function () { e.target.disabled = false; });
  };

  $("#openAcc").onclick = function () {
    ["accname", "accemail", "accpw"].forEach(function (i) { $("#" + i).value = ""; });
    msg("accstat", "");
    $("#accrole").innerHTML = allRoles().map(function (r) { return '<option value="' + esc(r.id) + '">' + esc(r.name) + "</option>"; }).join("");
    $("#accrole").value = "b-contributor";
    $("#accdlg").showModal(); $("#accname").focus();
  };
  $("#closeAcc").onclick = function () { $("#accdlg").close(); };
  $("#saveAcc").onclick = function (e) {
    var d = { name: $("#accname").value.trim(), email: $("#accemail").value.trim(), password: $("#accpw").value, role: $("#accrole").value };
    if (!d.name) return msg("accstat", "Enter the person's name.", 1);
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(d.email)) return msg("accstat", "Enter a valid email address.", 1);
    if (d.password.length < 8) return msg("accstat", "The password must be at least 8 characters.", 1);
    e.target.disabled = true;
    api("POST", "/api/users", d).then(function () {
      $("#accdlg").close(); say(__("Account created. Give :name their email and password.", {name: d.name}));
      renderAccounts();
    }, function (er) {
      var m = errText(er);
      if (/email.*taken/i.test(m)) m = "An account with that email already exists.";
      msg("accstat", m, 1);
    }).then(function () { e.target.disabled = false; });
  };

  // Show the accounts list whenever the Users page is drawn.
  var baseUsrTab = window.usrTab;
  window.usrTab = function () {
    var r = baseUsrTab.apply(this, arguments);
    renderAccounts();
    return r;
  };
  ["openAcc"].forEach(function (id) { $("#" + id).hidden = false; });
})();
