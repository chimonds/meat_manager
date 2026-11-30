/*
 * Butchery log: connects the original single-page app to the Laravel server.
 *
 * The app was written for Claude artifacts and reaches its storage through
 * `claude.use("db" | "user" | "downloads")`. This file provides the same calls,
 * backed by the Laravel API (/api/db/...), so the app code runs unchanged:
 *   db.collection(c).add(data) / .onSnapshot(next, error)
 *   db.doc("c/id").get() / .set(data) / .update(data) / .delete() / .acquire({holder, ttlMs})
 *   user.canEdit() / .me() / .profiles(ids) / .search(q)
 *   downloads.save({filename, data})
 *
 * Live updates: the server keeps a version number per collection. Open screens
 * check it every few seconds (and right after their own changes) and reload only
 * the lists that changed, which is what onSnapshot listeners receive.
 */
(function () {
  "use strict";
  var B = window.BUTCHERY || {};
  var POLL_MS = 4000, POLL_HIDDEN_MS = 30000;

  function api(method, url, body) {
    return fetch(url, {
      method: method,
      credentials: "same-origin",
      headers: {
        "Accept": "application/json",
        "Content-Type": "application/json",
        "X-CSRF-TOKEN": B.csrf || "",
        "X-Requested-With": "XMLHttpRequest"
      },
      body: body === undefined ? undefined : JSON.stringify(body)
    }).then(function (r) {
      if (r.status === 401 || r.status === 419) {
        // Signed out, or the session expired: back to the login page.
        window.location.href = "/login";
        var e0 = new Error("Signed out"); e0.code = "unauthenticated"; throw e0;
      }
      return r.text().then(function (t) {
        var j = null;
        try { j = t ? JSON.parse(t) : null; } catch (e) { j = null; }
        if (!r.ok) {
          var e = new Error((j && j.message) || ("Request failed (" + r.status + ")"));
          e.code = (j && j.code) || (r.status === 403 ? "permission_denied" : r.status === 422 ? "invalid_argument" : "http_" + r.status);
          e.status = r.status;
          throw e;
        }
        return j;
      });
    });
  }

  function colUrl(c) { return "/api/db/" + encodeURIComponent(c); }
  function docUrl(path) {
    var p = String(path).split("/");
    if (p.length !== 2 || !p[0] || !p[1]) throw new Error("Bad document path: " + path);
    return colUrl(p[0]) + "/" + encodeURIComponent(p[1]);
  }
  function copy(o) { return JSON.parse(JSON.stringify(o)); }

  // ---- live lists -----------------------------------------------------------
  var listeners = {};   // collection -> array of {next, error}
  var seen = {};        // collection -> version last delivered
  var timer = null, polling = false, again = false;

  function snapshotOf(rows) {
    return {
      docs: rows.map(function (r) {
        var d = copy(r), id = d.id; delete d.id;
        return { id: id, exists: true, data: function () { return copy(d); } };
      }),
      size: rows.length,
      empty: rows.length === 0
    };
  }

  function deliver(c) {
    return api("GET", colUrl(c)).then(function (rows) {
      var s = snapshotOf(rows || []);
      (listeners[c] || []).slice().forEach(function (l) { try { l.next(s); } catch (e) { console.error(e); } });
    }, function (err) {
      (listeners[c] || []).slice().forEach(function (l) { if (l.error) l.error(err); });
      throw err;
    });
  }

  function poll() {
    if (polling) { again = true; return; }
    polling = true;
    api("GET", "/api/db").then(function (vers) {
      vers = vers || {};
      var jobs = Object.keys(listeners).filter(function (c) {
        return listeners[c].length && (!(c in seen) || seen[c] !== (vers[c] || 0));
      }).map(function (c) {
        var v = vers[c] || 0;
        return deliver(c).then(function () { seen[c] = v; }, function () {});
      });
      return Promise.all(jobs);
    }).catch(function () { /* offline for a moment: try again on the next tick */ })
      .then(function () {
        polling = false;
        if (again) { again = false; poll(); }
        schedule();
      });
  }

  function schedule(soon) {
    clearTimeout(timer);
    timer = setTimeout(poll, soon ? 60 : (document.hidden ? POLL_HIDDEN_MS : POLL_MS));
  }
  document.addEventListener("visibilitychange", function () { if (!document.hidden) schedule(true); });

  // After this screen changes something, refresh straight away.
  function changed(x) { schedule(true); return x; }

  // ---- db ---------------------------------------------------------------------
  var db = Object.freeze({
    collection: function (c) {
      return {
        add: function (data) {
          return api("POST", colUrl(c), data).then(function (r) { changed(); return { id: r.id }; });
        },
        onSnapshot: function (next, error) {
          var l = { next: next, error: error };
          (listeners[c] = listeners[c] || []).push(l);
          delete seen[c];
          schedule(true);
          return function unsubscribe() {
            listeners[c] = (listeners[c] || []).filter(function (x) { return x !== l; });
          };
        },
        doc: function (id) { return db.doc(c + "/" + id); }
      };
    },
    doc: function (path) {
      var url = docUrl(path), id = String(path).split("/")[1];
      return {
        id: id,
        path: path,
        get: function () {
          return api("GET", url).then(function (r) {
            var d = r && r.exists ? r.data : undefined;
            return { id: id, exists: !!(r && r.exists), data: function () { return d === undefined ? undefined : copy(d); } };
          });
        },
        set: function (data) { return api("PUT", url, data).then(changed).then(function () {}); },
        update: function (data) { return api("PATCH", url, data).then(changed).then(function () {}); },
        delete: function () { return api("DELETE", url).then(changed).then(function () {}); },
        acquire: function (o) { return api("POST", url + "/acquire", o || {}); }
      };
    }
  });

  // ---- user ---------------------------------------------------------------------
  var me = (B.user || {});
  var user = Object.freeze({
    canEdit: function () { return Promise.resolve(!!me.isAdmin); },
    isOwner: function () { return Promise.resolve(!!me.isAdmin); },
    id: function () { return Promise.resolve(me.id || null); },
    me: function () { return Promise.resolve({ id: me.id || null, name: me.name || "" }); },
    profiles: function (ids) {
      ids = (ids || []).filter(Boolean);
      if (!ids.length) return Promise.resolve({});
      return api("POST", "/api/users/profiles", { ids: ids }).then(function (r) { return r || {}; }, function () { return {}; });
    },
    search: function (q) {
      return api("GET", "/api/users/search?q=" + encodeURIComponent(q || "")).then(function (r) { return r || []; }, function () { return []; });
    }
  });

  // ---- downloads ---------------------------------------------------------------
  var downloads = Object.freeze({
    save: function (o) {
      return new Promise(function (resolve) {
        var data = o.data, type = /\.pdf$/i.test(o.filename) ? "application/pdf"
          : /\.xlsx$/i.test(o.filename) ? "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
          : "application/octet-stream";
        var blob = data instanceof Blob ? data : new Blob([data], { type: type });
        var a = document.createElement("a");
        a.href = URL.createObjectURL(blob);
        a.download = o.filename || "download";
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 10000);
        resolve();
      });
    }
  });

  var caps = { db: db, user: user, downloads: downloads };
  window.claude = Object.freeze({
    use: function (name) { return Promise.resolve(caps[name] || null); }
  });
  window.butcheryApi = api; // used by the accounts screen
})();
