/* Opt-in browser notifications. Permission is only requested from a button press. */
(function () {
  'use strict';
  const box = document.getElementById('notif-push');
  if (!box) return;
  const meta = (n) => (document.querySelector('meta[name="' + n + '"]') || {}).content || '';
  const base = meta('app-base'), user = meta('user-id');
  const text = document.getElementById('notif-push-text');
  const button = document.getElementById('notif-push-btn');
  const store = {
    get: () => { try { return localStorage.getItem('lms-push-user'); } catch (e) { return null; } },
    set: (v) => { try { localStorage.setItem('lms-push-user', v); } catch (e) { /* private mode */ } },
  };
  const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  const iOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  let registration, subscription;

  function show(message, label) {
    box.hidden = false;
    text.textContent = message;
    button.hidden = !label;
    button.textContent = label || '';
    button.disabled = false;
  }

  async function post(path, data) {
    const res = await fetch(base + path, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'X-CSRF-Token': meta('csrf-token'), Accept: 'application/json' },
      body: new URLSearchParams(data),
    });
    if (!res.ok) throw new Error('Request failed');
  }

  const save = (sub) => { const j = sub.toJSON(); return post('/api/push/subscribe', { endpoint: j.endpoint, p256dh: j.keys.p256dh, auth: j.keys.auth }); };

  function render() {
    if (Notification.permission === 'denied') show('Notifications are blocked. Allow them in your browser’s site settings.');
    else if (subscription) show('Push is on for this device.', 'Turn off');
    else show('Get alerts even when this site is closed.', 'Turn on');
  }

  async function init() {
    if (!window.isSecureContext) return; // push requires HTTPS (or localhost)
    if (!supported) {
      if (iOS) show('On iPhone or iPad, use Share, then Add to Home Screen, and open the app from there to get alerts.');
      return;
    }
    registration = await navigator.serviceWorker.register(base + '/sw.js', { scope: base + '/' });
    subscription = await registration.pushManager.getSubscription();
    // Someone else signed in on this browser: never carry their subscription over.
    if (subscription && store.get() !== user) { await subscription.unsubscribe(); subscription = null; }
    else if (subscription) await save(subscription);
    render();
  }

  button.addEventListener('click', async () => {
    button.disabled = true;
    try {
      if (subscription) {
        await post('/api/push/unsubscribe', { endpoint: subscription.endpoint });
        await subscription.unsubscribe();
        subscription = null;
      } else if (await Notification.requestPermission() === 'granted') {
        const res = await fetch(base + '/api/push/key', { headers: { Accept: 'application/json' } });
        const key = (await res.json()).key.replace(/-/g, '+').replace(/_/g, '/');
        const bytes = Uint8Array.from(atob(key + '='.repeat((4 - key.length % 4) % 4)), (c) => c.charCodeAt(0));
        await navigator.serviceWorker.ready;
        const sub = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes });
        try { await save(sub); } catch (e) { await sub.unsubscribe(); throw e; }
        subscription = sub;
        store.set(user);
      }
      render();
    } catch (e) {
      show('Push could not be changed. Check your connection and try again.', subscription ? 'Turn off' : 'Turn on');
    }
  });

  // Logging out stops alerts on this device.
  document.querySelectorAll('form[action$="/logout"]').forEach((form) => form.addEventListener('submit', (e) => {
    if (!subscription) return;
    e.preventDefault();
    const sub = subscription;
    subscription = null;
    Promise.race([
      post('/api/push/unsubscribe', { endpoint: sub.endpoint }).then(() => sub.unsubscribe()),
      new Promise((done) => setTimeout(done, 1500)),
    ]).catch(() => {}).finally(() => form.submit());
  }));

  init().catch(() => show('Push is not available in this browser right now.'));
})();
