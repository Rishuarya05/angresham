/* =====================================================
   AngResham — the site does not zoom (owner's choice)
   - Phones: the viewport meta (user-scalable=no) + CSS touch-action
     stop pinch and double-tap zoom on Android; iPhone Safari ignores
     that meta, so its pinch gesture is stopped here.
   - Computers: Ctrl/⌘ + mouse wheel (or trackpad pinch) and
     Ctrl/⌘ + plus / minus / 0 are ignored.
   The product photo zoom (hold to zoom, full-screen viewer with
   pinch / double-tap) has its own code and keeps working.
   ===================================================== */
(function () {
    'use strict';
    var stop = function (e) { e.preventDefault(); };
    ['gesturestart', 'gesturechange', 'gestureend'].forEach(function (t) {
        document.addEventListener(t, stop, { passive: false });
    });
    window.addEventListener('wheel', function (e) {
        if (e.ctrlKey || e.metaKey) e.preventDefault();
    }, { passive: false });
    window.addEventListener('keydown', function (e) {
        if (!(e.ctrlKey || e.metaKey)) return;
        if (['+', '-', '=', '_', '0'].indexOf(e.key) !== -1 || ['NumpadAdd', 'NumpadSubtract', 'Numpad0'].indexOf(e.code) !== -1) {
            e.preventDefault();
        }
    });
})();
