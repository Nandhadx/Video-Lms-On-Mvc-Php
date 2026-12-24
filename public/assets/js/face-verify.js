/*
 * Face registration / verification / anti-cheat monitor.
 * The browser only produces a face descriptor from the live camera; the SERVER compares it with the
 * encrypted reference and decides pass/fail. Nothing here unlocks playback by itself: after a pass the
 * page is reloaded so the server renders the player, and every progress request is re-checked server-side.
 * Not liveness detection: a photo/video shown to the camera may pass.
 */
(function () {
  'use strict';
  var player = window.LMS_PLAYER || null;
  var CFG = (player && player.face) || window.LMS_FACE;
  if (!CFG) return;
  var CSRF = (player && player.csrf) || CFG.csrf;
  var EP = CFG.endpoints, POL = CFG.policy || {};
  var registerOnly = CFG.mode === 'register-only';

  function $(id) { return document.getElementById(id); }
  var el = {
    modal: $('faceModal'), title: $('faceModalTitle'), intro: $('face-intro'),
    consent: $('face-step-consent'), camera: $('face-step-camera'), review: $('face-step-review'), result: $('face-step-result'),
    consentCheck: $('face-consent-check'), alt: $('face-alt-contact'),
    stage: $('face-stage'), video: $('face-video'), overlay: $('face-overlay'), status: $('face-status'), bar: $('face-progress-bar'),
    preview: $('face-preview'), resIcon: $('face-result-icon'), resMsg: $('face-result-msg'),
    bConsent: $('face-consent-continue'), bStart: $('face-start-btn'), bCapture: $('face-capture-btn'),
    bRetake: $('face-retake-btn'), bSubmit: $('face-submit-btn'), bRetry: $('face-retry-btn'), bClose: $('face-close-btn'),
  };
  if (!el.modal) return;
  var bsModal = null;
  function modal() { return bsModal || (bsModal = window.bootstrap.Modal.getOrCreateInstance(el.modal)); }

  /* ---------------- small helpers ---------------- */
  function post(url, body) {
    return fetch(url, { method: 'POST', credentials: 'same-origin', keepalive: true,
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
      body: JSON.stringify(body) }).then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Unexpected server response.' }; }); });
  }
  function show(node, on) { if (node) node.hidden = !on; }
  function steps(which) {
    show(el.consent, which === 'consent'); show(el.camera, which === 'camera'); show(el.review, which === 'review'); show(el.result, which === 'result');
  }
  function buttons(list) {
    ['bConsent', 'bStart', 'bCapture', 'bRetake', 'bSubmit', 'bRetry', 'bClose'].forEach(function (k) { show(el[k], list.indexOf(k) !== -1); });
  }
  function status(msg, tone) {
    el.status.textContent = msg;
    el.stage.classList.toggle('is-ok', tone === 'ok'); el.stage.classList.toggle('is-bad', tone === 'bad');
  }
  function progress(p) {
    el.bar.style.width = p + '%'; el.bar.parentNode.setAttribute('aria-valuenow', String(p));
  }
  function result(ok, msg) {
    steps('result'); el.resIcon.textContent = ok ? '\u2713' : '\u2717'; el.resIcon.className = 'h1 mb-2 ' + (ok ? 'text-success' : 'text-danger');
    el.resMsg.textContent = msg;
  }
  function altText() {
    el.alt.textContent = POL.reviewContact ? 'No camera or prefer not to consent? Contact ' + POL.reviewContact + ' for alternative identity verification.'
      : 'No camera or prefer not to consent? Ask your instructor or administrator for alternative identity verification.';
  }
  function camError(e) {
    var n = e && e.name;
    if (n === 'NotAllowedError' || n === 'SecurityError') return 'Camera permission was denied. Allow camera access in your browser settings and try again.';
    if (n === 'NotFoundError' || n === 'OverconstrainedError') return 'No camera was found on this device.';
    if (n === 'NotReadableError' || n === 'AbortError') return 'The camera is being used by another application.';
    return 'The camera could not be started.';
  }

  /* ---------------- face-api loading (once) ---------------- */
  var libPromise = null, modelsPromise = null;
  function loadLib() {
    if (window.faceapi) return Promise.resolve(window.faceapi);
    if (libPromise) return libPromise;
    libPromise = new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = CFG.assets.replace(/\/$/, '') + '/face-api.min.js';
      s.onload = function () { window.faceapi ? resolve(window.faceapi) : reject(new Error('face-api missing')); };
      s.onerror = function () { libPromise = null; reject(new Error('face-api.min.js could not be loaded')); };
      document.head.appendChild(s);
    });
    return libPromise;
  }
  function loadModels() {
    if (modelsPromise) return modelsPromise;
    modelsPromise = loadLib().then(function (f) {
      return (f.tf && f.tf.ready ? f.tf.ready() : Promise.resolve()).then(function () { return f; });
    }).then(function (f) {
      var base = CFG.assets.replace(/\/$/, '') + '/models';
      return Promise.all([f.nets.ssdMobilenetv1.loadFromUri(base), f.nets.faceLandmark68Net.loadFromUri(base), f.nets.faceRecognitionNet.loadFromUri(base)]).then(function () { return f; });
    }).catch(function (e) { modelsPromise = null; throw e; });
    return modelsPromise;
  }

  /* ---------------- camera lifecycle (single stream, no duplicates) ---------------- */
  var stream = null, camPromise = null, interruptions = 0;
  function startCamera() {
    if (stream && stream.active) return Promise.resolve(stream);
    if (camPromise) return camPromise;
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) return Promise.reject({ name: 'NotFoundError' });
    camPromise = navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } }, audio: false })
      .then(function (s) {
        stream = s; camPromise = null; el.video.srcObject = s;
        s.getVideoTracks().forEach(function (t) { t.addEventListener('ended', onTrackEnded); });
        return el.video.play().catch(function () {}).then(function () {
          return new Promise(function (resolve) {
            var n = 0; (function wait() { if (el.video.videoWidth > 0 || n++ > 60) return resolve(s); setTimeout(wait, 50); })();
          });
        });
      }).catch(function (e) { camPromise = null; throw e; });
    return camPromise;
  }
  function stopCamera() {
    if (stream) { stream.getTracks().forEach(function (t) { t.removeEventListener('ended', onTrackEnded); t.stop(); }); }
    stream = null; camPromise = null; el.video.srcObject = null;
  }

  /* ---------------- detection ---------------- */
  function detectAll(f, withDescriptors) {
    var opts = new f.SsdMobilenetv1Options({ minConfidence: 0.5 });
    var q = f.detectAllFaces(el.video, opts);
    return withDescriptors ? q.withFaceLandmarks().withFaceDescriptors() : q;
  }
  function biggest(list) {
    return list.slice().sort(function (a, b) { var A = (a.detection || a).box, B = (b.detection || b).box; return B.width * B.height - A.width * A.height; })[0];
  }
  /** Position/size/clarity check for the registration photo. Returns a message when not good enough. */
  function qualityProblem(det) {
    var d = det.detection || det, vw = el.video.videoWidth || 640, vh = el.video.videoHeight || 480;
    if (d.score < 0.75) return 'Face is not clear enough. Improve the lighting.';
    if (d.box.width < vw * 0.22) return 'Move closer to the camera.';
    if (d.box.width > vw * 0.75) return 'Move a little further back.';
    var cx = d.box.x + d.box.width / 2, cy = d.box.y + d.box.height / 2;
    if (Math.abs(cx - vw / 2) > vw * 0.18 || Math.abs(cy - vh / 2) > vh * 0.2) return 'Centre your face inside the guide.';
    return null;
  }
  function delay(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

  /* ---------------- flow state ---------------- */
  var flow = { running: false, cancelled: false, type: 'start', afterPass: null, regDescriptor: null };
  function pausePlayer() { if (window.LMS_PLAYER_API) window.LMS_PLAYER_API.pause(); }
  function resumePlayer() { if (window.LMS_PLAYER_API) window.LMS_PLAYER_API.play(); }
  function openModal() { if (!el.modal.classList.contains('show')) modal().show(); }
  function closeModal() { flow.cancelled = true; stopCamera(); if (el.modal.classList.contains('show')) modal().hide(); flow.running = false; }

  /** Entry point for every kind of check. */
  function begin(type, reason, afterPass) {
    if (flow.running) return;
    flow.running = true; flow.cancelled = false; flow.type = type; flow.afterPass = afterPass || null;
    if (!registerOnly && (!player || POL.failPause !== false)) pausePlayer();
    altText(); openModal();
    el.title.textContent = type === 'register' ? 'Register your face' : 'Verify your identity';
    el.intro.textContent = reason || '';
    if (type === 'locked') { lockedView(); return; }
    if (type === 'register') { stage('consent', type); return; }
    if (type === 'consent') { stage('consent', type); return; }
    startVerifyStep();
  }
  function stage(which, type) {
    if (which === 'consent') {
      steps('consent'); el.consentCheck.checked = false; el.bConsent.disabled = true; buttons(['bConsent']);
      el.intro.textContent = type === 'register' ? 'This course checks who is watching. Please read this and register a reference face.' : 'This course uses face verification. Please confirm your consent to continue.';
    }
  }
  function lockedView() {
    steps('result'); el.resIcon.textContent = '\u23F8'; el.resIcon.className = 'h1 mb-2 text-warning';
    el.resMsg.textContent = 'Verification is temporarily locked after repeated failed attempts' + (CFG.lockedUntil ? ' (until ' + CFG.lockedUntil + ' server time)' : '') + '. ' +
      (POL.reviewContact ? 'Contact ' + POL.reviewContact + ' for manual review.' : 'Ask your instructor or administrator for a manual review.');
    buttons(['bClose']); flow.running = false;
  }

  /* ---------------- consent step ---------------- */
  el.consentCheck.addEventListener('change', function () { el.bConsent.disabled = !el.consentCheck.checked; });
  window.addEventListener('pageshow', function () {
    if (!el.consent.hidden) {
      el.consentCheck.checked = false;
      el.bConsent.disabled = true;
    }
  });
  el.bConsent.addEventListener('click', function () {
    if (!el.consentCheck.checked) return;
    if (flow.type === 'register') { startRegisterCamera(); return; }
    el.bConsent.disabled = true;
    post(EP.consent, { course_id: CFG.courseId, consent: true }).then(function (r) {
      if (r.ok) { flow.type = 'start'; startVerifyStep(); }
      else if (r.code === 'no_reference') { flow.type = 'register'; startRegisterCamera(); }
      else { result(false, r.error || 'Consent could not be saved.'); buttons(['bClose']); }
    });
  });

  /* ---------------- registration ---------------- */
  var captureTimer = null, lastGood = null, loopId = 0;
  function startRegisterCamera() {
    steps('camera'); buttons(['bStart']); progress(0); status('Camera is off. Press “Start camera” when you are ready.');
    el.intro.textContent = 'Look straight at the camera in good light. Only you should be in view.';
    el.bStart.onclick = function () {
      buttons([]); status('Starting camera…');
      Promise.all([startCamera(), loadModels()]).then(function (r) { registerLoop(r[1]); }).catch(function (e) { cameraFailed(e); });
    };
  }
  function cameraFailed(e) {
    if (window.console) console.error('[face-verify]', e);
    var isLib = e && e.message && /face-api|models|manifest|fetch|load|tensor|backend|shape|weights|json/i.test(e.message);
    var msg = isLib ? 'Face recognition could not start (' + String(e.message).slice(0, 120) + '). The files may be missing or from different versions; open ' + CFG.assets + '/check.html to diagnose.' : camError(e);
    stopCamera(); result(false, msg); buttons(['bRetry', 'bClose']);
    el.bRetry.onclick = function () { el.bRetry.onclick = null; if (flow.type === 'register') startRegisterCamera(); else startVerifyStep(); };
    if (!registerOnly) { reportEvent(/denied/i.test(msg) ? 'camera_permission_revoked' : 'camera_unavailable'); }
  }
  function registerLoop(f) {
    lastGood = null; buttons(['bCapture', 'bClose']); el.bCapture.disabled = true; progress(30);
    var myLoop = ++loopId;
    (function tick() {
      if (flow.cancelled || myLoop !== loopId) return;
      detectAll(f, false).then(function (faces) {
        if (flow.cancelled || myLoop !== loopId) return;
        if (faces.length === 0) { status('No face detected.', 'bad'); el.bCapture.disabled = true; lastGood = null; }
        else if (faces.length > 1) { status('More than one face detected. Only you should be in view.', 'bad'); el.bCapture.disabled = true; lastGood = null; }
        else { var p = qualityProblem(faces[0]); if (p) { status(p, 'bad'); el.bCapture.disabled = true; lastGood = null; } else { status('Face detected. Press Capture.', 'ok'); el.bCapture.disabled = false; lastGood = true; } }
        captureTimer = setTimeout(tick, 500);
      }).catch(function (e) { cameraFailed(e); });
    })();
    el.bCapture.onclick = function () {
      if (!lastGood) return;
      loopId++; clearTimeout(captureTimer); el.bCapture.disabled = true; status('Reading face…');
      detectAll(f, true).then(function (faces) {
        if (faces.length !== 1 || qualityProblem(faces[0])) { status('Capture failed. Hold still and try again.', 'bad'); return registerLoop(f); }
        flow.regDescriptor = Array.prototype.slice.call(faces[0].descriptor);
        var c = el.preview; c.width = el.video.videoWidth || 640; c.height = el.video.videoHeight || 480; c.getContext('2d').drawImage(el.video, 0, 0, c.width, c.height);
        steps('review'); buttons(['bRetake', 'bSubmit']);
      }).catch(cameraFailed);
    };
    el.bRetake.onclick = function () { flow.regDescriptor = null; steps('camera'); registerLoop(f); };
    el.bSubmit.onclick = function () {
      el.bSubmit.disabled = true;
      post(EP.register, { descriptor: flow.regDescriptor, consent: true, course_id: registerOnly ? 0 : CFG.courseId }).then(function (r) {
        el.bSubmit.disabled = false; flow.regDescriptor = null;
        if (!r.ok) { result(false, r.error || 'Registration failed.'); buttons(['bRetry', 'bClose']); el.bRetry.onclick = function () { el.bRetry.onclick = null; startRegisterCamera(); }; return; }
        if (registerOnly) { stopCamera(); result(true, 'Your reference face is saved.'); buttons([]); setTimeout(function () { location.reload(); }, 900); return; }
        loopId++; flow.type = 'start'; steps('camera'); startVerifyStep(true);
      });
    };
  }

  /* ---------------- verification ---------------- */
  var attemptsLeft = null;
  function startVerifyStep(cameraAlreadyOn) {
    steps('camera'); progress(0); attemptsLeft = null;
    el.intro.textContent = flow.type === 'periodic' ? 'Periodic check: look at the camera for a moment.' : 'Look straight at the camera. This takes a few seconds.';
    if (cameraAlreadyOn && stream) { runVerify(); return; }
    status('Camera is off. Press “Start camera” when you are ready.'); buttons(['bStart', 'bClose']);
    el.bClose.hidden = !registerOnly && POL.failPause !== false && flow.type !== 'locked' ? true : false;
    el.bStart.onclick = function () { buttons([]); status('Starting camera…'); runVerify(); };
  }
  function runVerify() {
    Promise.all([startCamera(), loadModels()]).then(function (r) {
      status('Checking…'); buttons([]);
      return post(EP.session, { course_id: CFG.courseId, lesson_id: CFG.lessonId, type: flow.type === 'register' ? 'start' : flow.type }).then(function (s) {
        if (!s.ok) {
          stopCamera();
          if (s.code === 'no_reference') { flow.type = 'register'; steps('consent'); stage('consent', 'register'); return; }
          if (s.code === 'no_consent') { flow.type = 'consent'; stage('consent', 'consent'); return; }
          if (s.code === 'locked') { CFG.lockedUntil = s.locked_until || null; lockedView(); return; }
          result(false, s.error || 'Verification could not be started.'); buttons(['bRetry', 'bClose']); el.bRetry.onclick = function () { el.bRetry.onclick = null; startVerifyStep(); }; return;
        }
        return verifyLoop(r[1], s.token);
      });
    }).catch(cameraFailed);
  }
  function verifyLoop(f, token) {
    var good = 0, noFaceSince = Date.now(), submitting = false, t0 = Date.now();
    (function tick() {
      if (flow.cancelled || submitting) return;
      detectAll(f, true).then(function (faces) {
        if (flow.cancelled) return;
        var n = faces.length, submitNow = false, face = null;
        if (n === 0) {
          good = 0; progress(10); status('Looking for your face…', 'bad');
          if (Date.now() - noFaceSince > 7000) { submitNow = true; }
        } else {
          noFaceSince = Date.now(); face = biggest(faces);
          if (n > 1 && POL.multiFace) { good = 0; status('More than one face visible. Only the student should be in view.', 'bad'); if (++multi >= 2) { submitNow = true; } }
          else { multi = 0; good++; progress(Math.min(90, 40 + good * 25)); status('Hold still…', 'ok'); if (good >= 2) submitNow = true; }
        }
        if (Date.now() - t0 > 60000) { stopCamera(); result(false, 'Verification timed out. Please try again.'); buttons(['bRetry', 'bClose']); el.bRetry.onclick = function () { el.bRetry.onclick = null; startVerifyStep(); }; return; }
        if (!submitNow) { setTimeout(tick, 500); return; }
        submitting = true; progress(95); status('Verifying…');
        post(EP.verify, { token: token, descriptor: face ? Array.prototype.slice.call(face.descriptor) : null, face_count: n,
          meta: { det_score: face ? face.detection.score : 0, face_count: n, ua_mobile: /Mobi|Android/i.test(navigator.userAgent), models: 'ssd+68+rec' } }).then(function (r) { verified(r, f); });
      }).catch(cameraFailed);
    })();
  }
  var multi = 0;
  function verified(r, f) {
    if (r.ok) {
      stopCamera(); progress(100); result(true, 'Identity verified.'); buttons([]); interruptions = 0;
      var go = flow.afterPass;
      setTimeout(function () {
        flow.running = false;
        if (CFG.locked) { location.reload(); return; }       // server now renders the protected player
        closeModal(); lastVerified = Date.now(); if (go) go(); else resumePlayer(); startMonitor();
      }, 800);
      return;
    }
    if (r.status === 'locked') { CFG.lockedUntil = r.locked_until || null; stopCamera(); lockedView(); return; }
    if (r.status === 'register') { stopCamera(); flow.type = 'register'; stage('consent', 'register'); return; }
    if (r.status === 'retry' && r.reason !== 'mismatch') {
      // Camera/detection problem or uncertain match: never counted against the student; start a fresh session.
      status(r.message, 'bad'); setTimeout(runVerify, 1200); return;
    }
    stopCamera();
    var more = r.status === 'retry' && POL.failRetry !== false;
    result(false, r.message + (r.status === 'failed' ? ' ' + (POL.reviewContact ? 'Contact ' + POL.reviewContact + ' for manual review.' : 'Ask your instructor or administrator for a manual review.') : ''));
    buttons(more || r.status === 'failed' ? ['bRetry', 'bClose'] : ['bClose']);
    el.bRetry.onclick = function () { el.bRetry.onclick = null; startVerifyStep(); };
  }

  el.bClose.addEventListener('click', function () { closeModal(); });

  /* ---------------- anti-cheat: event reporting ---------------- */
  var sentAt = {}, sentTotal = 0;
  function reportEvent(type, meta) {
    if (registerOnly || !CFG.courseId) return;
    var now = Date.now();
    if (sentTotal >= 40 || (sentAt[type] && now - sentAt[type] < 5000)) return;
    sentAt[type] = now; sentTotal++;
    post(EP.event, { course_id: CFG.courseId, lesson_id: CFG.lessonId, type: type, meta: meta || {} }).catch(function () {});
  }
  function onTrackEnded() {
    interruptions++; reportEvent(interruptions >= 3 ? 'repeated_interruptions' : 'camera_disconnected', { count: interruptions });
    if (monitorOn) { stopMonitor(); pausePlayer(); begin('periodic', 'The camera stopped. Please reconnect it and verify again.'); }
  }
  document.addEventListener('visibilitychange', function () { if (document.hidden && !registerOnly && !CFG.locked) reportEvent('tab_hidden'); });
  window.addEventListener('blur', function () { if (!registerOnly && !CFG.locked) reportEvent('window_blur'); });
  document.addEventListener('fullscreenchange', function () { if (!document.fullscreenElement && wasFullscreen && !registerOnly) reportEvent('fullscreen_exit'); wasFullscreen = !!document.fullscreenElement; });
  var wasFullscreen = false;
  if (navigator.permissions && navigator.permissions.query && !registerOnly) {
    navigator.permissions.query({ name: 'camera' }).then(function (p) {
      p.onchange = function () { if (p.state === 'denied') { reportEvent('camera_permission_revoked'); if (monitorOn) { stopMonitor(); pausePlayer(); begin('periodic', 'Camera access was turned off. Please allow it and verify again.'); } } };
    }).catch(function () {});
  }

  /* ---------------- periodic verification + passive monitor ---------------- */
  var lastVerified = Date.now(), dueTimer = null, monitorOn = false, monTimer = null, monVideo = null, absentSince = null, multiTicks = 0;
  function startDueTimer() {
    if (dueTimer || !POL.periodic || !POL.matching) return;
    dueTimer = setInterval(function () {
      if (document.hidden || flow.running) return;
      // Re-check slightly early so the server-side grant (interval + 1 min) never lapses mid-playback.
      if (Date.now() - lastVerified >= POL.intervalMinutes * 60000 - 15000) { stopMonitor(); begin('periodic', 'Time for a quick identity check. Playback is paused.'); }
    }, 5000);
  }
  function startMonitor() {
    if (monitorOn || !POL.matching || !(POL.absence || POL.multiFace) || registerOnly || CFG.locked) return;
    monitorOn = true;
    // Camera stays on only while the monitor runs; detection every 2 s without descriptors keeps CPU low.
    Promise.all([startCamera(), loadModels()]).then(function (r) {
      var f = r[1]; absentSince = null; multiTicks = 0;
      (function tick() {
        if (!monitorOn) return;
        if (document.hidden || flow.running) { monTimer = setTimeout(tick, 2000); return; }
        detectAll(f, false).then(function (faces) {
          if (!monitorOn) return;
          var n = faces.length;
          if (n === 0) { absentSince = absentSince || Date.now(); }
          else absentSince = null;
          multiTicks = (n > 1 && POL.multiFace) ? multiTicks + 1 : 0;
          if (POL.absence && absentSince && Date.now() - absentSince > POL.absenceSeconds * 1000) {
            reportEvent('face_absent_prolonged', { seconds: POL.absenceSeconds }); stopMonitor(); begin('periodic', 'We could not see you for a while. Playback is paused.'); return;
          }
          if (multiTicks >= 2) { reportEvent('multiple_faces', { faces: n }); stopMonitor(); begin('suspicious', 'More than one person was visible. Playback is paused.'); return; }
          monTimer = setTimeout(tick, 2000);
        }).catch(function () { monTimer = setTimeout(tick, 4000); });
      })();
    }).catch(function (e) { monitorOn = false; stopCamera(); reportEvent(/denied|permission/i.test(camError(e)) ? 'camera_permission_revoked' : 'camera_unavailable'); });
  }
  function stopMonitor() { monitorOn = false; clearTimeout(monTimer); monTimer = null; if (!flow.running) stopCamera(); }

  // Server says verification is needed (heartbeat/answer returned face_required): pause + prompt.
  document.addEventListener('lms:face-required', function (e) {
    if (flow.running) return; stopMonitor();
    begin((e.detail && e.detail.type) || 'periodic', 'Identity verification is required to continue.');
  });

  // Release camera and timers when leaving the page.
  function cleanup() { clearInterval(dueTimer); dueTimer = null; stopMonitor(); stopCamera(); }
  window.addEventListener('pagehide', cleanup);
  window.addEventListener('beforeunload', cleanup);

  /* ---------------- boot ---------------- */
  var open = $('face-open-btn'), reg = $('face-register-btn');
  if (open) open.addEventListener('click', function () { flow.running = false; begin(CFG.type || 'start', 'This lesson is protected.'); });
  if (reg) reg.addEventListener('click', function () { flow.running = false; begin('register', 'Register or update the face used for identity checks.'); });
  if (!registerOnly) {
    if (CFG.locked) { begin(CFG.type || 'start', 'This lesson is protected. Please verify your identity to start.'); }
    else { startDueTimer(); startMonitor(); }
  }
})();
