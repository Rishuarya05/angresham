/* =====================================================
   AngResham admin — Shop the video (admin/homepage/videos.php)
   Makes the chosen video much smaller in the admin's browser before it is uploaded:
   it plays once into a canvas at most 960 px tall and is recorded again (MediaRecorder,
   about 1 Mbit/s: a 30-second reel ≈ 3–4 MB instead of 30–80 MB), cut to its first
   N seconds, and a cover picture is taken from it. Sound is dropped unless
   "Keep the video's sound" is ticked. Browsers that can't record upload the file as
   it is (the server still checks the size).
   ===================================================== */
(function () {
    'use strict';
    const form = document.querySelector('[data-video-form]');
    if (!form) return;
    const inp       = form.querySelector('[data-video-input]');
    const posterInp = form.querySelector('[data-video-poster]');
    const soundInp  = form.querySelector('[data-video-sound]');
    const keepSound = form.querySelector('[data-keep-sound]');
    const box       = form.querySelector('[data-video-status]');
    const barEl     = box.querySelector('.vid-bar i');
    const msgEl     = box.querySelector('small');
    const preview   = form.querySelector('[data-video-preview]');
    const MAX_BYTES = +inp.dataset.maxBytes || 25 * 1048576;
    const MAX_SECS  = +inp.dataset.maxSeconds || 60;
    const LONG_SIDE = 960;                       // cards are ~240 px wide, so this stays sharp on any screen

    let original = null, busy = false, job = 0, abortJob = null, restartWhenVisible = false, previewUrl = '';

    const toast    = (m, v) => (window.AGAdmin && window.AGAdmin.toast ? window.AGAdmin.toast(m, v) : window.alert(m));
    const fmtSize  = b => b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
    const fmtTime  = s => { s = Math.max(1, Math.round(s)); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); };
    const delay    = ms => new Promise(r => setTimeout(r, ms));
    const toBlob   = (c, type, q) => new Promise(r => c.toBlob(r, type, q));

    function status(kind, text, pct) {
        box.hidden = false;
        box.className = 'vid-progress' + (kind ? ' ' + kind : '');
        msgEl.textContent = text;
        if (pct != null) barEl.style.setProperty('--p', Math.min(100, Math.round(pct * 100)) + '%');
    }
    function lock(on) {
        busy = on;
        form.querySelectorAll('button:not([type="button"])').forEach(b => { b.disabled = on; });
    }
    function setFile(input, file) {
        const d = new DataTransfer();
        if (file) d.items.add(file);
        input.files = d.files;
    }
    function showPreview(file) {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = file ? URL.createObjectURL(file) : '';
        preview.hidden = !file;
        if (file) preview.src = previewUrl; else preview.removeAttribute('src');
    }
    function fail(text) {
        original = null;
        inp.value = '';
        setFile(posterInp, null);
        soundInp.value = '0';
        showPreview(null);
        status('bad', text);
        lock(false);
    }
    function canRecord() {
        return !!(window.MediaRecorder && window.DataTransfer && HTMLCanvasElement.prototype.captureStream);
    }
    /** MP4 (H.264) plays everywhere, iPhones included; WebM only where the browser can't record MP4. */
    function pickType(withSound) {
        const list = withSound
            ? ['video/mp4;codecs=avc1.42E01F,mp4a.40.2', 'video/mp4;codecs=avc1,mp4a.40.2', 'video/mp4', 'video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm']
            : ['video/mp4;codecs=avc1.42E01F', 'video/mp4;codecs=avc1', 'video/mp4', 'video/webm;codecs=vp9', 'video/webm;codecs=vp8', 'video/webm'];
        return list.find(t => { try { return MediaRecorder.isTypeSupported(t); } catch (e) { return false; } }) || '';
    }
    function seekTo(v, t) {
        return new Promise(res => {
            if (Math.abs(v.currentTime - t) < 0.01 && v.readyState >= 2) { res(); return; }
            const done = () => { v.removeEventListener('seeked', done); clearTimeout(timer); res(); };
            const timer = setTimeout(done, 4000);
            v.addEventListener('seeked', done);
            v.currentTime = t;
        });
    }
    /** The video plays visibly (small, in the progress box) — browsers may pause hidden videos. */
    function loadVideo(file) {
        return new Promise((resolve, reject) => {
            const v = document.createElement('video');
            v.className = 'vid-working';
            v.muted = true; v.playsInline = true; v.preload = 'auto';
            v.setAttribute('playsinline', '');
            const url = URL.createObjectURL(file);
            const timer = setTimeout(() => { reject(new Error('timeout')); }, 30000);
            v.onloadeddata = () => { clearTimeout(timer); resolve({ v, url }); };
            v.onerror = () => { clearTimeout(timer); URL.revokeObjectURL(url); reject(new Error('decode')); };
            v.src = url;
            box.appendChild(v);
        });
    }
    function unload(loaded) {
        if (!loaded) return;
        try { loaded.v.pause(); loaded.v.removeAttribute('src'); loaded.v.load(); } catch (e) { /* gone */ }
        loaded.v.remove();
        URL.revokeObjectURL(loaded.url);
    }
    function frameSize(v) {
        const sw = v.videoWidth, sh = v.videoHeight;
        const sc = Math.min(1, LONG_SIDE / Math.max(sw, sh));
        return [Math.max(2, Math.round(sw * sc / 2) * 2), Math.max(2, Math.round(sh * sc / 2) * 2)];
    }
    /** Cover picture only (when the video is uploaded as it is). */
    async function coverOnly(v) {
        try {
            const [w, h] = frameSize(v);
            const c = document.createElement('canvas'); c.width = w; c.height = h;
            await seekTo(v, Math.min(1, (isFinite(v.duration) ? v.duration : 3) / 3));
            c.getContext('2d').drawImage(v, 0, 0, w, h);
            return await toBlob(c, 'image/webp', 0.8);
        } catch (e) { return null; }
    }

    /** Plays the video once into a canvas and records it smaller. Resolves to the result, or null if cancelled. */
    async function compress(v, token, wantSound) {
        const [w, h] = frameSize(v);
        const canvas = document.createElement('canvas'); canvas.width = w; canvas.height = h;
        const ctx = canvas.getContext('2d');
        const dur = isFinite(v.duration) && v.duration > 0 ? v.duration : MAX_SECS;
        const limit = Math.min(dur, MAX_SECS);

        // Sound goes only into the recording (the admin doesn't hear it play)
        let audioCtx = null, audioTracks = [], withSound = false;
        if (wantSound) {
            try {
                const AC = window.AudioContext || window.webkitAudioContext;
                audioCtx = new AC();
                const src = audioCtx.createMediaElementSource(v);
                const dest = audioCtx.createMediaStreamDestination();
                src.connect(dest);
                await Promise.race([audioCtx.resume(), delay(1500)]);
                audioTracks = dest.stream.getAudioTracks();
                withSound = audioCtx.state === 'running' && audioTracks.length > 0;
                v.muted = !withSound;
            } catch (e) { withSound = false; v.muted = true; }
        }
        try { await v.play(); }                              // with sound the browser may refuse: go on without it
        catch (e) {
            if (!withSound) throw e;
            withSound = false; v.muted = true;
            await v.play();
        }
        v.pause();
        await seekTo(v, 0);
        if (token !== job) { if (audioCtx) audioCtx.close().catch(() => {}); return null; }

        const stream = canvas.captureStream(30);
        if (withSound) audioTracks.forEach(t => stream.addTrack(t));
        const type = pickType(withSound);
        const opts = { videoBitsPerSecond: Math.round(Math.min(1400000, Math.max(500000, w * h * 2))) };
        if (type) opts.mimeType = type;
        if (withSound) opts.audioBitsPerSecond = 64000;
        const rec = new MediaRecorder(stream, opts);
        const chunks = [];
        rec.ondataavailable = e => { if (e.data && e.data.size) chunks.push(e.data); };
        const stopped = new Promise(res => { rec.onstop = res; });

        let done = false, timer = 0, coverP = null;
        const coverAt = Math.min(1, limit / 3);
        const finish = () => {
            if (done) return;
            done = true;
            v.pause();
            if (rec.state !== 'inactive') rec.stop();
        };
        abortJob = finish;
        const tick = () => {
            if (done) return;
            ctx.drawImage(v, 0, 0, w, h);
            if (!coverP && v.currentTime >= coverAt) coverP = toBlob(canvas, 'image/webp', 0.8);
            if (v.currentTime >= limit) finish();
        };
        if (v.requestVideoFrameCallback) {
            const cb = () => { tick(); if (!done) v.requestVideoFrameCallback(cb); };
            v.requestVideoFrameCallback(cb);
        } else {
            timer = setInterval(tick, 1000 / 30);
        }
        v.addEventListener('ended', finish);
        v.addEventListener('timeupdate', () => {
            if (!done && token === job) status('', 'Making the video smaller… ' + Math.min(99, Math.round(v.currentTime / limit * 100)) + '%. Keep this tab open.', v.currentTime / limit);
        });
        ctx.drawImage(v, 0, 0, w, h);
        rec.start(1000);
        try { await v.play(); } catch (e) { finish(); }
        await stopped;
        clearInterval(timer);
        abortJob = null;
        stream.getTracks().forEach(t => t.stop());
        if (audioCtx) audioCtx.close().catch(() => {});
        if (token !== job) return null;

        const cover = coverP ? await coverP : await toBlob(canvas, 'image/webp', 0.8);
        const mime = (rec.mimeType || type || 'video/webm').split(';')[0];
        return {
            blob: new Blob(chunks, { type: mime }), cover, withSound,
            ext: /mp4/.test(mime) ? 'mp4' : 'webm',
            seconds: limit, trimmed: dur > MAX_SECS + 0.5,
        };
    }

    async function run() {
        if (!original) return;
        const token = ++job;
        if (abortJob) abortJob();
        restartWhenVisible = false;
        lock(true);
        setFile(posterInp, null);
        soundInp.value = '0';
        showPreview(null);
        status('', 'Opening the video…', 0);

        let loaded = null;
        try { loaded = await loadVideo(original); }
        catch (e) {
            if (token === job) fail('This video can’t be played in this browser, so shoppers may not be able to play it either. Save it as an MP4 and choose it again.');
            return;
        }
        if (token !== job) { unload(loaded); return; }
        const v = loaded.v;
        if (!v.videoWidth) { unload(loaded); fail('No picture was found in this file. Please choose a video.'); return; }

        let result = null;
        if (canRecord()) {
            try { result = await compress(v, token, keepSound.checked); } catch (e) { result = null; }
        }
        if (token !== job) { unload(loaded); return; }

        const playableAsIs = /^video\/(mp4|webm|quicktime)$/.test(original.type) || /\.(mp4|m4v|mov|webm)$/i.test(original.name);
        let file, cover, sound, text;
        if (result && result.blob.size > 0 && (result.trimmed || !playableAsIs || result.blob.size < original.size)) {
            file  = new File([result.blob], 'video.' + result.ext, { type: result.blob.type || 'video/' + result.ext });
            cover = result.cover;
            sound = result.withSound;
            const saved = Math.round((1 - file.size / original.size) * 100);
            text = 'Ready to upload: ' + fmtSize(original.size) + ' → ' + fmtSize(file.size) + (saved > 0 ? ' (' + saved + '% smaller)' : '') +
                   ' · ' + fmtTime(result.seconds) + (sound ? ' · with sound' : ' · no sound') +
                   (result.trimmed ? ' · cut to the first ' + MAX_SECS + ' seconds' : '') +
                   (keepSound.checked && !sound ? '. The sound could not be kept in this browser.' : '') +
                   (result.ext === 'webm' ? '. Saved as WebM, which some iPhones can’t play — Chrome or Edge on a computer make an MP4.' : '');
        } else {
            file  = original;
            cover = (result && result.cover) || await coverOnly(v);
            sound = keepSound.checked;
            text  = 'Ready to upload: ' + fmtSize(file.size) + (result
                ? ' (it was already small, so it is kept as it is).'
                : '. This browser can’t make videos smaller, so it uploads as it is — Chrome or Edge on a computer make it much smaller.');
        }
        unload(loaded);
        if (token !== job) return;

        if (file.size > MAX_BYTES) {
            fail('This video is ' + fmtSize(file.size) + ', over the ' + fmtSize(MAX_BYTES) + ' limit. Please use a shorter video' + (canRecord() ? '.' : ', or choose it in Chrome or Edge on a computer.'));
            return;
        }
        setFile(inp, file);
        setFile(posterInp, cover ? new File([cover], 'cover.' + (cover.type === 'image/webp' ? 'webp' : cover.type === 'image/jpeg' ? 'jpg' : 'png'), { type: cover.type }) : null);
        soundInp.value = sound ? '1' : '0';
        showPreview(file);
        status('ok', text, 1);
        lock(false);
    }

    inp.addEventListener('change', () => {
        const f = inp.files && inp.files[0];
        if (!f) {                                        // cleared
            original = null; job++;
            if (abortJob) abortJob();
            box.hidden = true; showPreview(null); setFile(posterInp, null); soundInp.value = '0';
            lock(false);
            return;
        }
        original = f;
        run();
    });
    keepSound.addEventListener('change', () => { if (original) run(); });

    // A video in a hidden tab stops drawing frames, so start again when the tab is back in front
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && busy && original) {
            job++;
            if (abortJob) abortJob();
            restartWhenVisible = true;
        } else if (!document.hidden && restartWhenVisible && original) {
            run();
            status('', 'Started again — please keep this tab in front until the video is ready.', 0);
        }
    });

    form.addEventListener('submit', e => {
        if (busy) {
            e.preventDefault();
            toast('Wait a moment — the video is still being made smaller.', 'bad');
            return;
        }
        if (!form.querySelector('input[name="ids[]"]')) {
            e.preventDefault();
            toast('Choose the saree this video shows.', 'bad');
            const q = form.querySelector('.pick-q');
            if (q) q.focus();
            return;
        }
        if (inp.files && inp.files[0]) status('', 'Uploading ' + fmtSize(inp.files[0].size) + '…', 1);
    });
})();
