(function () {
  const mediaElements = document.querySelectorAll('video.video-js');
  mediaElements.forEach(function (media) {
    const playerHost = media.parentElement;
    if (playerHost) {
      playerHost.addEventListener('contextmenu', function (event) {
        event.preventDefault();
      });
    }
  });

  if (!window.videojs) {
    if (mediaElements.length) console.error('Video.js did not load; native video controls are active.');
    return;
  }

  mediaElements.forEach(function (media) {
    const isLearningPlayer = media.id === 'lms-video';
    const player = window.videojs(media, {
      fluid: true,
      responsive: true,
      aspectRatio: '16:9',
      controlBar: {
        children: [
          'playToggle',
          'volumePanel',
          'currentTimeDisplay',
          'timeDivider',
          'durationDisplay',
          'progressControl',
          'fullscreenToggle',
        ],
      },
    });

    if (isLearningPlayer) {
      window.LMS_VIDEOJS_PLAYER = player;
      const markerStates = new Map();
      const markersById = new Map();

      function formatTimestamp(seconds) {
        const total = Math.max(0, Math.floor(Number(seconds) || 0));
        return Math.floor(total / 60) + ':' + String(total % 60).padStart(2, '0');
      }

      function applyMarkerState(marker, status) {
        marker.classList.toggle('is-passed', status === 'passed');
        marker.classList.toggle('is-active', status === 'active');
        const label = 'Question checkpoint ' + marker.dataset.checkpointNumber
          + ' at ' + marker.dataset.checkpointTime;
        marker.title = label + (status === 'passed' ? ' - answered' : '');
        marker.setAttribute('aria-label', label + (status === 'passed' ? ', answered' : ''));
      }

      function renderQuestionMarkers() {
        const config = window.LMS_PLAYER;
        const holder = player.el().querySelector('.vjs-progress-holder');
        const duration = Number(player.duration()) || Number(config && config.duration);
        if (!holder || !config || !Array.isArray(config.gates) || !Number.isFinite(duration) || duration <= 0) return;

        holder.querySelectorAll('.vjs-question-marker').forEach(function (marker) {
          marker.remove();
        });
        markersById.clear();

        config.gates.forEach(function (gate, index) {
          const timestamp = Number(gate.timestamp);
          const id = String(gate.lesson_question_id);
          if (!Number.isFinite(timestamp) || timestamp < 0 || timestamp > duration) return;

          const marker = document.createElement('span');
          marker.className = 'vjs-question-marker';
          marker.dataset.checkpointNumber = String(index + 1);
          marker.dataset.checkpointTime = formatTimestamp(timestamp);
          marker.style.left = (timestamp / duration * 100) + '%';
          marker.textContent = String(index + 1);
          marker.setAttribute('role', 'img');

          const status = markerStates.get(id) || (gate.passed ? 'passed' : 'pending');
          markerStates.set(id, status);
          applyMarkerState(marker, status);
          holder.appendChild(marker);
          markersById.set(id, marker);
        });
      }

      window.LMS_SET_CHECKPOINT_MARKER_STATE = function (questionId, status) {
        const id = String(questionId);
        markerStates.set(id, status);
        const marker = markersById.get(id);
        if (marker) applyMarkerState(marker, status);
      };

      player.ready(renderQuestionMarkers);
      player.on('loadedmetadata', renderQuestionMarkers);
      player.on('durationchange', renderQuestionMarkers);
    }
  });
})();
