(function () {
  const CFG = window.LMS_PLAYER;
  if (!CFG) return;

  const state = {
    maxPermitted: CFG.maxPermitted || 0,
    gates: (CFG.gates || []).slice().sort((a, b) => a.timestamp - b.timestamp),
    fired: {},
    openGate: null,
    lastHeartbeat: 0,
    lastPos: CFG.startAt || 0,
    adapter: null,
    modal: null,
    restarting: false,
    utterance: null,
    speechRequest: 0,
    audioContext: null,
  };

  function csrfHeaders() {
    return {
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': CFG.csrf,
    };
  }

  function postJSON(url, body) {
    return fetch(url, { method: 'POST', headers: csrfHeaders(), body: JSON.stringify(body), credentials: 'same-origin' })
      .then(r => r.json());
  }

  function mediaUrl(path) {
    if (!path) return '';
    return CFG.mediaBase.replace(/\/$/, '') + '/' + String(path).replace(/^\//, '');
  }

  function showYoutubePlayerError(message) {
    const alert = document.getElementById('youtube-player-error');
    const text = document.getElementById('youtube-player-error-message');
    if (!alert || !text) return;
    text.textContent = message;
    alert.classList.remove('alert-info');
    alert.classList.add('alert-warning');
  }

  /* ---------- adapters ---------- */
  function createMp4Adapter(video) {
    video.currentTime = CFG.startAt || 0;
    let seeking = false;

    video.addEventListener('seeking', function () {
      seeking = true;
      if (video.currentTime > state.maxPermitted + 0.35) {
        video.currentTime = state.maxPermitted;
      }
    });
    video.addEventListener('seeked', function () {
      if (video.currentTime > state.maxPermitted + 0.35) {
        video.currentTime = state.maxPermitted;
        return;
      }
      seeking = false;
      onTick(video.currentTime);
    });
    video.addEventListener('timeupdate', function () {
      if (seeking) return;
      onTick(video.currentTime);
    });

    return {
      getTime: () => video.currentTime || 0,
      setTime: (t) => { video.currentTime = t; },
      pause: () => video.pause(),
      play: () => video.play().catch(() => {}),
      onTick: null,
    };
  }

  function createYoutubeAdapter(el) {
    // Best-effort: poll time, clamp with seekTo
    let player = null;
    let timer = null;
    const ready = new Promise(function (resolve) {
      function boot() {
        const src = el.getAttribute('data-src') || '';
        const m = src.match(/embed\/([^?]+)/);
        const id = m ? m[1] : '';
        if (!id) {
          showYoutubePlayerError('The YouTube video URL is invalid.');
          resolve();
          return;
        }
        el.innerHTML = '';
        const host = document.createElement('div');
        host.id = 'yt-host';
        host.style.width = '100%';
        host.style.height = '100%';
        el.appendChild(host);
        player = new YT.Player('yt-host', {
          videoId: id,
          playerVars: { rel: 0, modestbranding: 1, enablejsapi: 1, playsinline: 1, origin: location.origin },
          events: {
            onReady: function () {
              const iframe = player.getIframe();
              iframe.title = 'YouTube video player';
              iframe.style.width = '100%';
              iframe.style.height = '100%';
              if (CFG.startAt) player.seekTo(CFG.startAt, true);
              timer = setInterval(function () {
                try {
                  const t = player.getCurrentTime();
                  if (t > state.maxPermitted + 0.5) {
                    player.seekTo(state.maxPermitted, true);
                  }
                  onTick(t);
                } catch (e) {}
              }, 400);
              resolve();
            },
            onError: function (event) {
              if (timer) clearInterval(timer);
              const messages = {
                2: 'YouTube rejected the video identifier or player settings.',
                5: 'This browser could not decode the embedded video.',
                100: 'This video is unavailable on YouTube.',
                101: 'The video owner does not allow playback in embedded players.',
                150: 'The video owner does not allow playback in embedded players.',
                153: 'YouTube could not verify the embedded player request.',
              };
              showYoutubePlayerError(
                messages[event.data] || 'The embedded video could not be played in this browser.'
              );
              resolve();
            },
          },
        });
        if (!player) {
          showYoutubePlayerError('The YouTube player could not be initialized.');
          resolve();
        }
      }
      if (window.YT && window.YT.Player) boot();
      else {
        const tag = document.createElement('script');
        tag.src = 'https://www.youtube.com/iframe_api';
        window.onYouTubeIframeAPIReady = boot;
        tag.onerror = function () {
          showYoutubePlayerError('The YouTube player could not load. Check your connection or open the video on YouTube.');
          resolve();
        };
        document.head.appendChild(tag);
      }
    });

    return {
      getTime: () => (player && player.getCurrentTime ? player.getCurrentTime() : 0),
      setTime: (t) => {
        if (!player || !player.seekTo) throw new Error('YouTube player is not ready.');
        player.seekTo(t, true);
      },
      pause: () => { if (player && player.pauseVideo) player.pauseVideo(); },
      play: () => { if (player && player.playVideo) player.playVideo(); },
      ready: ready,
    };
  }

  function createVimeoAdapter(iframe) {
    let player = null;
    const ready = new Promise(function (resolve) {
      function boot() {
        player = new Vimeo.Player(iframe);
        player.setCurrentTime(CFG.startAt || 0).catch(() => {});
        player.on('timeupdate', function (data) {
          if (data.seconds > state.maxPermitted + 0.5) {
            player.setCurrentTime(state.maxPermitted).catch(() => {});
            return;
          }
          onTick(data.seconds);
        });
        player.on('seeked', function (data) {
          if (data.seconds > state.maxPermitted + 0.5) {
            player.setCurrentTime(state.maxPermitted).catch(() => {});
          }
        });
        resolve();
      }
      if (window.Vimeo && window.Vimeo.Player) boot();
      else {
        const tag = document.createElement('script');
        tag.src = 'https://player.vimeo.com/api/player.js';
        tag.onload = boot;
        document.head.appendChild(tag);
      }
    });

    return {
      getTime: () => 0,
      setTime: (t) => {
        if (!player) return Promise.reject(new Error('Vimeo player is not ready.'));
        return player.setCurrentTime(t);
      },
      pause: () => { if (player) player.pause().catch(() => {}); },
      play: () => { if (player) player.play().catch(() => {}); },
      ready: ready,
      asyncGetTime: () => player ? player.getCurrentTime() : Promise.resolve(0),
    };
  }

  /* ---------- timeline ---------- */
  function onTick(t) {
    state.lastPos = t;
    // Fire gates
    for (let i = 0; i < state.gates.length; i++) {
      const g = state.gates[i];
      if (state.fired[g.lesson_question_id] || g.passed) continue;
      if (t + 0.15 >= g.timestamp) {
        state.fired[g.lesson_question_id] = true;
        openGate(g);
        break;
      }
    }
    // Heartbeat every ~5s
    const now = Date.now();
    if (now - state.lastHeartbeat > 5000) {
      state.lastHeartbeat = now;
      heartbeat(t);
    }
  }

  function heartbeat(t) {
    postJSON(CFG.endpoints.progress, {
      position: Math.floor(t),
      delta_spent: 5,
    }).then(function (res) {
      if (res && res.face_required) {
        if (state.adapter) state.adapter.pause();
        document.dispatchEvent(new CustomEvent('lms:face-required', { detail: { type: res.face_type } }));
        return;
      }
      if (!res.ok) return;
      state.maxPermitted = res.max_permitted;
      updateMaxLabel();
      if (res.lesson_completed) {
        showLessonCompleted();
      }
    }).catch(() => {});
  }

  function showLessonCompleted() {
    const status = document.getElementById('lesson-status');
    if (status) {
      status.textContent = 'completed';
      status.className = 'badge text-bg-success';
    }

    const lessonLink = document.querySelector('[data-curriculum-lesson-id="' + CFG.lessonId + '"]');
    const marker = lessonLink && lessonLink.querySelector('.curriculum-lesson-status');
    if (marker) marker.textContent = '✓';

    const nextLesson = document.getElementById('next-lesson-action');
    if (nextLesson) nextLesson.classList.remove('d-none');
  }

  function updateMaxLabel() {
    const el = document.getElementById('max-permitted-label');
    if (el) el.textContent = 'Allowed to ' + state.maxPermitted + 's';
  }

  /* ---------- question modal ---------- */
  function openGate(g) {
    stopQuestionSpeech(true);
    state.openGate = g;
    if (window.LMS_SET_CHECKPOINT_MARKER_STATE) {
      window.LMS_SET_CHECKPOINT_MARKER_STATE(g.lesson_question_id, 'active');
    }
    if (g.pause_video !== false && state.adapter) state.adapter.pause();

    const modalEl = document.getElementById('qModal');
    state.modal = bootstrap.Modal.getOrCreateInstance(modalEl);

    document.getElementById('qTitle').textContent = g.title || 'Question';
    document.getElementById('qDesc').textContent = g.description || '';
    document.getElementById('qDiff').textContent = (g.difficulty || '').toUpperCase();
    document.getElementById('qMeta').textContent = 'Checkpoint · ' + formatTs(g.timestamp);
    document.getElementById('qAttempts').textContent = attemptsText(g);
    document.getElementById('qSpeakButton').textContent = 'Read question aloud';
    setQuestionMediaStatus('');
    document.getElementById('qFeedback').className = 'alert d-none mt-3 mb-0';
    document.getElementById('qExplain').className = 'small mt-2 d-none';
    document.getElementById('qExplain').textContent = '';
    document.getElementById('qSubmit').classList.remove('d-none');
    document.getElementById('qContinue').classList.add('d-none');
    document.getElementById('qContinue').onclick = null;
    document.getElementById('qSubmit').disabled = false;
    document.getElementById('qSubmit').textContent = 'Submit answer';
    document.getElementById('qRewatch').disabled = false;
    document.getElementById('qContinue').disabled = false;

    const imgWrap = document.getElementById('qImageWrap');
    const img = document.getElementById('qImage');
    if (g.image) {
      img.src = mediaUrl(g.image);
      imgWrap.classList.remove('d-none');
    } else {
      imgWrap.classList.add('d-none');
    }

    const hintBtn = document.getElementById('qHintBtn');
    if (g.hint) {
      hintBtn.classList.remove('d-none');
      hintBtn.onclick = function () {
        const explanation = document.getElementById('qExplain');
        explanation.textContent = 'Hint: ' + g.hint;
        explanation.classList.remove('d-none');
      };
    } else {
      hintBtn.classList.add('d-none');
    }

    renderBody(g);
    if (!g.passed && g.attempts_remaining === 0) {
      document.getElementById('qFeedback').className = 'alert alert-danger mt-3 mb-0';
      document.getElementById('qFeedback').textContent = 'Maximum attempts reached.';
      document.getElementById('qSubmit').classList.add('d-none');
      const continueButton = document.getElementById('qContinue');
      continueButton.classList.remove('d-none');
      continueButton.onclick = function () {
        if (!g.passed && window.LMS_SET_CHECKPOINT_MARKER_STATE) {
          window.LMS_SET_CHECKPOINT_MARKER_STATE(g.lesson_question_id, 'pending');
        }
        state.modal.hide();
        state.openGate = null;
        if (g.resume_after_answer !== false && state.adapter) state.adapter.play();
      };
      document.querySelectorAll('#qBody input, #qBody button, #qBody canvas').forEach(function (control) {
        if (control.matches('input, button')) control.disabled = true;
        if (control.matches('canvas')) control.style.pointerEvents = 'none';
      });
    } else {
      document.getElementById('qContinue').disabled = false;
    }
    state.modal.show();
  }

  function rewatchFromBeginning() {
    if (state.restarting) return;
    if (!state.openGate || !state.adapter || typeof state.adapter.setTime !== 'function') {
      setQuestionMediaStatus('The video player is not ready to restart this lesson.');
      return;
    }

    const rewatchButton = document.getElementById('qRewatch');
    const submitButton = document.getElementById('qSubmit');
    const continueButton = document.getElementById('qContinue');
    state.restarting = true;
    rewatchButton.disabled = true;
    submitButton.disabled = true;
    continueButton.disabled = true;

    function showRestartError() {
      state.restarting = false;
      rewatchButton.disabled = false;
      submitButton.disabled = false;
      continueButton.disabled = false;
      setQuestionMediaStatus('The video could not be restarted. You can try again or exit the lesson.');
    }

    let seekResult;
    try {
      seekResult = state.adapter.setTime(0);
    } catch (error) {
      showRestartError();
      return;
    }

    Promise.resolve(seekResult).then(function () {
      state.fired = {};
      state.gates.forEach(function (gate) {
        if (gate.passed || gate.attempts_remaining === 0) {
          state.fired[gate.lesson_question_id] = true;
        }
      });
      state.lastPos = 0;
      state.openGate = null;
      setQuestionMediaStatus('');
      document.getElementById('qModal').addEventListener('hidden.bs.modal', function () {
        state.restarting = false;
        if (state.adapter) state.adapter.play();
      }, { once: true });
      state.modal.hide();
    }).catch(showRestartError);
  }

  function attemptsText(g) {
    if (g.attempts_remaining === null) return 'Attempts: unlimited';
    return 'Attempts remaining: ' + (g.attempts_remaining == null ? '—' : g.attempts_remaining);
  }

  function formatTs(s) {
    s = Math.floor(s);
    const m = Math.floor(s / 60), sec = s % 60;
    return m + ':' + String(sec).padStart(2, '0');
  }

  function setQuestionMediaStatus(message) {
    const status = document.getElementById('qMediaStatus');
    if (!status) return;
    status.textContent = message;
    status.classList.toggle('d-none', !message);
  }

  function findLocalVoice(synth) {
    const voices = synth.getVoices();
    const language = (navigator.language || '').toLowerCase();
    return voices.find(function (voice) {
      return voice.localService && language && voice.lang.toLowerCase().startsWith(language);
    }) || voices.find(function (voice) {
      return voice.localService;
    }) || null;
  }

  function waitForLocalVoice(synth) {
    const currentVoice = findLocalVoice(synth);
    if (currentVoice) return Promise.resolve(currentVoice);

    return new Promise(function (resolve) {
      let settled = false;
      const finish = function (timedOut) {
        if (settled) return;
        const voice = findLocalVoice(synth);
        if (!voice && !timedOut) return;
        settled = true;
        window.clearTimeout(timeout);
        synth.removeEventListener('voiceschanged', onVoicesChanged);
        resolve(voice);
      };
      const onVoicesChanged = function () { finish(false); };
      const timeout = window.setTimeout(function () {
        finish(true);
      }, 1500);
      synth.addEventListener('voiceschanged', onVoicesChanged);
    });
  }

  function stopQuestionSpeech(clearStatus) {
    state.speechRequest += 1;
    const utterance = state.utterance;
    state.utterance = null;
    if (window.speechSynthesis) window.speechSynthesis.cancel();
    const button = document.getElementById('qSpeakButton');
    if (button) button.textContent = 'Read question aloud';
    if (clearStatus) setQuestionMediaStatus('');
  }

  function readQuestionAloud() {
    const synth = window.speechSynthesis;
    if (!synth || typeof window.SpeechSynthesisUtterance !== 'function') {
      setQuestionMediaStatus('Speech is not supported by this browser. Try a browser with local speech voices enabled.');
      return;
    }

    const gate = state.openGate;
    if (!gate) return;
    const body = document.getElementById('qBody');
    const text = [
      gate.title || 'Question',
      gate.description || '',
      body ? body.textContent : '',
    ].map(function (part) {
      return String(part).replace(/\s+/g, ' ').trim();
    }).filter(Boolean).join('. ');
    if (!text) {
      setQuestionMediaStatus('There is no question text available to read aloud.');
      return;
    }

    const request = ++state.speechRequest;
    waitForLocalVoice(synth).then(function (voice) {
      if (request !== state.speechRequest || !state.openGate) return;
      if (!voice) {
        setQuestionMediaStatus('No local speech voice is available. Enable or install a local voice in your browser or device settings.');
        return;
      }

      synth.cancel();
      const utterance = new SpeechSynthesisUtterance(text);
      utterance.voice = voice;
      utterance.lang = voice.lang || navigator.language;
      state.utterance = utterance;
      const button = document.getElementById('qSpeakButton');
      utterance.onstart = function () {
        if (state.utterance === utterance && button) button.textContent = 'Stop reading';
      };
      utterance.onend = function () {
        if (state.utterance !== utterance) return;
        state.utterance = null;
        if (button) button.textContent = 'Read question aloud';
      };
      utterance.onerror = function () {
        if (state.utterance !== utterance) return;
        state.utterance = null;
        if (button) button.textContent = 'Read question aloud';
        setQuestionMediaStatus('The local speech voice could not read this question. Check your device voice settings and try again.');
      };
      try {
        synth.speak(utterance);
      } catch (error) {
        state.utterance = null;
        if (button) button.textContent = 'Read question aloud';
        setQuestionMediaStatus('The local speech voice could not start. Check your device voice settings and try again.');
      }
    });
  }

  function playQuestionPopupSound() {
    if (!CFG.preferences || !CFG.preferences.questionPopupSound) return;
    const AudioContext = window.AudioContext || window.webkitAudioContext;
    if (!AudioContext) {
      setQuestionMediaStatus('Popup sound is not supported by this browser.');
      return;
    }

    try {
      state.audioContext = state.audioContext || new AudioContext();
      const context = state.audioContext;
      const playTone = function () {
        if (!document.getElementById('qModal').classList.contains('show')) return;
        [659, 880].forEach(function (frequency, index) {
          const start = context.currentTime + index * 0.13;
          const oscillator = context.createOscillator();
          const gain = context.createGain();
          oscillator.frequency.value = frequency;
          gain.gain.setValueAtTime(0.0001, start);
          gain.gain.exponentialRampToValueAtTime(0.045, start + 0.015);
          gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.12);
          oscillator.connect(gain);
          gain.connect(context.destination);
          oscillator.start(start);
          oscillator.stop(start + 0.13);
        });
      };
      Promise.resolve(context.state === 'suspended' ? context.resume() : null)
        .then(playTone)
        .catch(function () {
          setQuestionMediaStatus('The browser blocked the popup sound. Interact with the page and try enabling sound again.');
        });
    } catch (error) {
      setQuestionMediaStatus('The popup sound could not be played by this browser.');
    }
  }

  function playAnswerFeedbackSound(isCorrect) {
    const AudioContext = window.AudioContext || window.webkitAudioContext;
    if (!AudioContext) {
      setQuestionMediaStatus('Answer feedback sound is not supported by this browser.');
      return;
    }

    try {
      if (!state.audioContext || state.audioContext.state === 'closed') {
        state.audioContext = new AudioContext();
      }
      const context = state.audioContext;
      const frequencies = isCorrect ? [523.25, 659.25, 783.99] : [392, 293.66];
      const spacing = isCorrect ? 0.11 : 0.18;
      const playTones = function () {
        frequencies.forEach(function (frequency, index) {
          const start = context.currentTime + index * spacing;
          const oscillator = context.createOscillator();
          const gain = context.createGain();
          oscillator.type = 'sine';
          oscillator.frequency.setValueAtTime(frequency, start);
          gain.gain.setValueAtTime(0.0001, start);
          gain.gain.exponentialRampToValueAtTime(0.055, start + 0.012);
          gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.14);
          oscillator.connect(gain);
          gain.connect(context.destination);
          oscillator.start(start);
          oscillator.stop(start + 0.15);
        });
      };
      Promise.resolve(context.state === 'suspended' ? context.resume() : null)
        .then(playTones)
        .catch(function () {
          setQuestionMediaStatus('The browser blocked the answer feedback sound.');
        });
    } catch (error) {
      setQuestionMediaStatus('The answer feedback sound could not be played by this browser.');
    }
  }

  function celebrateCorrectAnswer() {
    if (typeof window.confetti !== 'function') {
      setQuestionMediaStatus('The correct-answer celebration could not be loaded.');
      return;
    }
    try {
      window.confetti({
        particleCount: 65,
        spread: 60,
        startVelocity: 35,
        origin: { y: 0.55 },
        zIndex: 2000,
        disableForReducedMotion: true,
      });
    } catch (error) {
      setQuestionMediaStatus('The correct-answer celebration could not be played.');
    }
  }

  function renderBody(g) {
    const box = document.getElementById('qBody');
    box.innerHTML = '';
    box.classList.remove('list-group');
    delete box.dataset.response;
    const type = g.type_slug;
    const payload = g.payload || {};

    if (type === 'hotspot') {
      box.innerHTML = '<p class="small text-muted">Click the correct area on the image.</p>';
      if (g.image) {
        const wrap = document.createElement('div');
        wrap.className = 'position-relative d-inline-block';
        wrap.style.maxWidth = '100%';
        const im = document.createElement('img');
        im.src = mediaUrl(g.image);
        im.className = 'img-fluid rounded border';
        im.style.cursor = 'crosshair';
        let click = null;
        im.addEventListener('click', function (e) {
          const rect = im.getBoundingClientRect();
          const x = ((e.clientX - rect.left) / rect.width) * 100;
          const y = ((e.clientY - rect.top) / rect.height) * 100;
          click = { x: Math.round(x * 10) / 10, y: Math.round(y * 10) / 10 };
          wrap.querySelectorAll('.hs-dot').forEach(n => n.remove());
          const dot = document.createElement('div');
          dot.className = 'hs-dot';
          dot.style.cssText = 'position:absolute;width:14px;height:14px;border-radius:50%;background:#0d6efd;border:2px solid #fff;transform:translate(-50%,-50%);left:' + click.x + '%;top:' + click.y + '%;';
          wrap.appendChild(dot);
          box.dataset.response = JSON.stringify(click);
        });
        wrap.appendChild(im);
        box.appendChild(wrap);
      }
      return;
    }

    if (type === 'puzzle') {
      const list = document.createElement('div');
      list.id = 'puzzle-list';
      const pieces = (payload.pieces || []).slice();
      pieces.forEach(function (p) {
        const row = document.createElement('div');
        row.className = 'border rounded p-2 mb-2 d-flex gap-2 align-items-center puzzle-piece';
        row.dataset.id = p.id;
        row.setAttribute('draggable', 'true');
        row.style.cursor = 'grab';
        const handle = document.createElement('span');
        handle.className = 'text-muted';
        handle.setAttribute('aria-hidden', 'true');
        handle.textContent = '↕';
        row.appendChild(handle);
        if (p.piece_image) {
          const im = document.createElement('img');
          im.src = mediaUrl(p.piece_image);
          im.height = 40;
          im.className = 'rounded border';
          row.appendChild(im);
        }
        const span = document.createElement('span');
        span.textContent = p.piece_text || '';
        span.className = 'flex-grow-1';
        row.appendChild(span);
        const controls = document.createElement('span');
        controls.className = 'btn-group btn-group-sm';
        const up = document.createElement('button');
        up.type = 'button';
        up.className = 'btn btn-outline-secondary';
        up.textContent = '↑';
        up.setAttribute('aria-label', 'Move puzzle piece up');
        up.dataset.move = '-1';
        const down = document.createElement('button');
        down.type = 'button';
        down.className = 'btn btn-outline-secondary';
        down.textContent = '↓';
        down.setAttribute('aria-label', 'Move puzzle piece down');
        down.dataset.move = '1';
        controls.append(up, down);
        row.appendChild(controls);
        list.appendChild(row);
      });
      box.appendChild(list);
      function updatePuzzleControls() {
        const rows = Array.from(list.querySelectorAll('.puzzle-piece'));
        rows.forEach(function (item, index) {
          item.querySelector('[data-move="-1"]').disabled = index === 0;
          item.querySelector('[data-move="1"]').disabled = index === rows.length - 1;
        });
      }
      list.addEventListener('click', function (event) {
        const button = event.target.closest('button[data-move]');
        if (!button) return;
        const item = button.closest('.puzzle-piece');
        const sibling = Number(button.dataset.move) < 0 ? item.previousElementSibling : item.nextElementSibling;
        if (!sibling) return;
        if (Number(button.dataset.move) < 0) list.insertBefore(item, sibling);
        else list.insertBefore(sibling, item);
        updatePuzzleControls();
      });
      list.addEventListener('dragstart', function (event) {
        const item = event.target.closest('.puzzle-piece');
        if (!item) return;
        event.dataTransfer.setData('text/plain', item.dataset.id);
        event.dataTransfer.effectAllowed = 'move';
      });
      list.addEventListener('dragover', function (event) {
        const target = event.target.closest('.puzzle-piece');
        const draggedId = event.dataTransfer.getData('text/plain');
        const dragged = list.querySelector('.puzzle-piece[data-id="' + draggedId + '"]');
        if (!target || !dragged || target === dragged) return;
        event.preventDefault();
        const bounds = target.getBoundingClientRect();
        list.insertBefore(dragged, event.clientY < bounds.top + bounds.height / 2 ? target : target.nextSibling);
      });
      list.addEventListener('drop', function (event) {
        if (event.target.closest('.puzzle-piece')) event.preventDefault();
        updatePuzzleControls();
      });
      updatePuzzleControls();
      if (window.Sortable) {
        Sortable.create(list, { animation: 150 });
      }
      return;
    }

    if (type === 'draw') {
      const w = payload.canvas_width || 640;
      const h = payload.canvas_height || 400;
      box.innerHTML = '<p class="small text-muted">Draw your answer, then submit. This may require instructor review.</p>' +
        '<canvas id="draw-canvas" class="border rounded bg-white w-100" height="' + h + '"></canvas>' +
        '<div class="mt-2 d-flex gap-2"><button type="button" class="btn btn-sm btn-outline-secondary" id="draw-clear">Clear</button></div>';
      const canvas = document.getElementById('draw-canvas');
      canvas.width = Math.min(w, box.clientWidth || w);
      const ctx = canvas.getContext('2d');
      ctx.strokeStyle = '#111';
      ctx.lineWidth = 2;
      let drawing = false;
      let hasDrawing = false;
      canvas.style.touchAction = 'none';
      function pos(e) {
        const r = canvas.getBoundingClientRect();
        const cx = e.clientX - r.left;
        const cy = e.clientY - r.top;
        return { x: cx * (canvas.width / r.width), y: cy * (canvas.height / r.height) };
      }
      canvas.addEventListener('pointerdown', e => {
        drawing = true;
        canvas.setPointerCapture(e.pointerId);
        const p = pos(e);
        ctx.beginPath();
        ctx.moveTo(p.x, p.y);
      });
      canvas.addEventListener('pointermove', e => {
        if (!drawing) return;
        const p = pos(e);
        ctx.lineTo(p.x, p.y);
        ctx.stroke();
        hasDrawing = true;
        canvas.dataset.hasDrawing = 'true';
      });
      canvas.addEventListener('pointerup', () => drawing = false);
      canvas.addEventListener('pointercancel', () => drawing = false);
      document.getElementById('draw-clear').onclick = () => {
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        hasDrawing = false;
        canvas.dataset.hasDrawing = 'false';
      };
      canvas.dataset.hasDrawing = 'false';
      return;
    }

    // options types
    const opts = payload.options || [];
    const multi = !!(g.allow_multiple || payload.multiple);
    opts.forEach(function (o) {
      const id = 'opt-' + o.id;
      const lab = document.createElement('label');
      lab.className = 'list-group-item list-group-item-action d-flex gap-2 align-items-center';
      lab.classList.add('question-option');
      const input = document.createElement('input');
      input.type = multi ? 'checkbox' : 'radio';
      input.name = 'qopt';
      input.value = o.id;
      input.className = 'form-check-input m-0 flex-shrink-0';
      lab.appendChild(input);
      if (o.option_image) {
        const im = document.createElement('img');
        im.src = mediaUrl(o.option_image);
        im.height = 48;
        im.width = 48;
        im.className = 'rounded border question-option-image flex-shrink-0';
        lab.appendChild(im);
      }
      const span = document.createElement('span');
      span.className = 'question-option-text flex-grow-1';
      span.textContent = o.option_text || '';
      lab.appendChild(span);
      const mark = document.createElement('span');
      mark.className = 'question-option-mark d-none';
      mark.setAttribute('aria-hidden', 'true');
      lab.appendChild(mark);
      box.appendChild(lab);
    });
    box.classList.add('list-group');
  }

  function collectResponse(g) {
    const type = g.type_slug;
    if (type === 'hotspot') {
      const raw = document.getElementById('qBody').dataset.response;
      if (!raw) return null;
      return JSON.parse(raw);
    }
    if (type === 'puzzle') {
      const ids = [];
      document.querySelectorAll('#puzzle-list .puzzle-piece').forEach(el => ids.push(parseInt(el.dataset.id, 10)));
      return { order: ids };
    }
    if (type === 'draw') {
      const canvas = document.getElementById('draw-canvas');
      if (!canvas || canvas.dataset.hasDrawing !== 'true') return null;
      return { drawing_data_url: canvas.toDataURL('image/png') };
    }
    const ids = [];
    document.querySelectorAll('#qBody input:checked').forEach(el => ids.push(parseInt(el.value, 10)));
    if (!ids.length) return null;
    return { option_ids: ids };
  }

  function markSelectedOptionsCorrect() {
    document.querySelectorAll('#qBody input:checked').forEach(function (input) {
      const label = input.closest('.question-option');
      const mark = label && label.querySelector('.question-option-mark');
      if (!label || !mark) return;
      label.classList.add('border-success', 'bg-success-subtle');
      mark.textContent = '✓';
      mark.classList.remove('d-none');
      mark.setAttribute('aria-label', 'Correct answer');
      mark.removeAttribute('aria-hidden');
    });
  }

  document.getElementById('qSubmit').addEventListener('click', function () {
    const g = state.openGate;
    if (!g) return;
    const response = collectResponse(g);
    if (!response) {
      const feedback = document.getElementById('qFeedback');
      feedback.className = 'alert alert-info mt-3 mb-0';
      feedback.textContent = 'Please provide an answer before submitting.';
      return;
    }
    const btn = document.getElementById('qSubmit');
    const rewatchButton = document.getElementById('qRewatch');
    btn.disabled = true;
    rewatchButton.disabled = true;
    const previousFeedback = document.getElementById('qFeedback');
    previousFeedback.className = 'alert d-none mt-3 mb-0';
    previousFeedback.textContent = '';
    const explanation = document.getElementById('qExplain');
    explanation.textContent = '';
    explanation.classList.add('d-none');
    postJSON(CFG.endpoints.answer, {
      lesson_question_id: g.lesson_question_id,
      response: response,
    }).then(function (res) {
      btn.disabled = false;
      rewatchButton.disabled = false;
      if (!res.ok) {
        const feedback = document.getElementById('qFeedback');
        feedback.className = 'alert alert-danger mt-3 mb-0';
        feedback.textContent = res.error || 'The answer could not be submitted.';
        return;
      }
      const fb = document.getElementById('qFeedback');
      fb.className = 'alert mt-3 mb-0 alert-' + (res.is_correct ? 'success' : (res.needs_review ? 'info' : 'danger'));
      fb.textContent = res.feedback || (res.is_correct ? 'Correct' : 'Incorrect');
      fb.classList.remove('d-none');
      if (res.is_correct === true) {
        playAnswerFeedbackSound(true);
        celebrateCorrectAnswer();
        markSelectedOptionsCorrect();
      } else if (res.is_correct === false && !res.needs_review) {
        playAnswerFeedbackSound(false);
      }

      const explanationText = [...new Set([res.explanation, res.learning_notes]
        .filter(value => typeof value === 'string' && value.trim() !== ''))]
        .join('\n\n');
      explanation.textContent = explanationText;
      explanation.classList.toggle('d-none', explanationText === '');

      if (typeof res.max_permitted === 'number') {
        state.maxPermitted = res.max_permitted;
        updateMaxLabel();
      }

      g.passed = !!(res.is_correct || res.needs_review);
      if (window.LMS_SET_CHECKPOINT_MARKER_STATE) {
        window.LMS_SET_CHECKPOINT_MARKER_STATE(g.lesson_question_id, g.passed ? 'passed' : 'active');
      }
      g.attempt_count = (g.attempt_count || 0) + 1;
      g.attempts_remaining = res.attempts_remaining;
      document.getElementById('qAttempts').textContent = attemptsText(g);

      const canContinue = res.is_correct || res.needs_review || res.attempts_remaining === 0 || !g.is_mandatory;
      if (canContinue) {
        btn.classList.add('d-none');
        const cont = document.getElementById('qContinue');
        cont.disabled = false;
        cont.classList.remove('d-none');
        cont.onclick = function () {
          if (!g.passed && window.LMS_SET_CHECKPOINT_MARKER_STATE) {
            window.LMS_SET_CHECKPOINT_MARKER_STATE(g.lesson_question_id, 'pending');
          }
          state.modal.hide();
          state.openGate = null;
          if (res.resume !== false && state.adapter) state.adapter.play();
          if (res.lesson_completed) {
            showLessonCompleted();
          }
        };
      } else {
        btn.disabled = false;
        btn.textContent = 'Try again';
      }
    }).catch(function () {
      btn.disabled = false;
      rewatchButton.disabled = false;
      const feedback = document.getElementById('qFeedback');
      feedback.className = 'alert alert-danger mt-3 mb-0';
      feedback.textContent = 'Your answer could not be submitted. Please try again.';
    });
  });

  /* ---------- boot ---------- */
  function boot() {
    const videoJsPlayer = window.LMS_VIDEOJS_PLAYER;
    const v = videoJsPlayer
      ? videoJsPlayer.el().querySelector('video')
      : document.getElementById('lms-video');
    const yt = document.getElementById('lms-youtube');
    const vim = document.getElementById('lms-vimeo');
    if (v) state.adapter = createMp4Adapter(v);
    else if (yt) state.adapter = createYoutubeAdapter(yt);
    else if (vim) state.adapter = createVimeoAdapter(vim);

    const questionModal = document.getElementById('qModal');
    const rewatchButton = document.getElementById('qRewatch');
    if (rewatchButton) rewatchButton.addEventListener('click', rewatchFromBeginning);
    if (questionModal) {
      questionModal.addEventListener('shown.bs.modal', function () {
        if (!state.openGate) return;
        playQuestionPopupSound();
        if (CFG.preferences && CFG.preferences.readQuestionsAloud) readQuestionAloud();
      });
      questionModal.addEventListener('hide.bs.modal', function () {
        stopQuestionSpeech(true);
      });
    }
    const speakButton = document.getElementById('qSpeakButton');
    if (speakButton) {
      speakButton.addEventListener('click', function () {
        if (state.utterance) {
          stopQuestionSpeech(false);
          return;
        }
        readQuestionAloud();
      });
    }
    updateMaxLabel();
    // Small, read-only surface for face-verify.js (pause/resume the active player).
    window.LMS_PLAYER_API = {
      pause: function () { if (state.adapter) state.adapter.pause(); },
      play: function () { if (state.adapter) state.adapter.play(); },
      hasPlayer: function () { return !!state.adapter; },
    };
  }
  boot();
})();
