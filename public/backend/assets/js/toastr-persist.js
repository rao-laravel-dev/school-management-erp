// Keeps a toastr message alive across a page reload / navigation.
// Many pages do: toastr.success(msg); location.reload();  -> the toast would vanish at once.
// Every toastr call is remembered in sessionStorage for its own timeOut (default 5 s); on the next page load the
// still-valid ones are shown again for the remaining time. Load it right after toastr.min.js (needs jQuery).
(function () {
    if (typeof toastr === 'undefined' || typeof sessionStorage === 'undefined') { return; }

    var KEY = 'ss_toastr_queue';
    var TYPES = ['success', 'error', 'warning', 'info'];
    var replaying = false;
    var shownNow = []; // type + text already shown on this page load (an inline flash toast runs before DOM ready)

    function load() {
        try { return JSON.parse(sessionStorage.getItem(KEY) || '[]'); } catch (e) { return []; }
    }
    function save(list) {
        try { sessionStorage.setItem(KEY, JSON.stringify(list)); } catch (e) { }
    }
    function alive(list) {
        var now = Date.now();
        return list.filter(function (m) { return now - m.t < m.ttl; });
    }

    // remember every toast shown by the page
    TYPES.forEach(function (type) {
        var original = toastr[type];
        toastr[type] = function (message, title, opts) {
            if (!replaying) {
                shownNow.push(type + "|" + message);
                var ttl = Number((opts && opts.timeOut) || (toastr.options && toastr.options.timeOut) || 5000);
                if (ttl > 0) {
                    var list = alive(load());
                    list.push({ type: type, message: message, title: title || '', opts: opts || {}, t: Date.now(), ttl: ttl });
                    save(list);
                }
            }
            return original.apply(toastr, arguments);
        };
    });

    // show again what a reload cut short (remaining time only)
    $(function () {
        var list = alive(load());
        save(list);
        var now = Date.now();
        replaying = true;
        list.forEach(function (m) {
            if (shownNow.indexOf(m.type + "|" + m.message) !== -1) { return; } // same toast already on screen: do not show it twice
            var remaining = m.ttl - (now - m.t);
            if (remaining < 1500) { remaining = 1500; }
            var opts = $.extend({}, m.opts, { timeOut: remaining, extendedTimeOut: 2000 });
            toastr[m.type](m.message, m.title, opts);
        });
        replaying = false;
    });
})();
