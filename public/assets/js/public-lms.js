(function () {
  if (window.lucide) window.lucide.createIcons();

  var feedback = document.querySelector('[data-course-action-feedback]');
  function showFeedback(message, isError) {
    if (!feedback) return;
    feedback.textContent = message;
    feedback.classList.remove('d-none', 'alert-success', 'alert-danger');
    feedback.classList.add(isError ? 'alert-danger' : 'alert-success');
  }

  var wishlist = document.querySelector('.lms-wishlist');
  if (wishlist) {
    var key = 'lms-wishlist-' + wishlist.dataset.course;
    var label = wishlist.querySelector('[data-wishlist-label]');
    var saved = false;

    function renderWishlistState(isSaved) {
      saved = isSaved;
      wishlist.setAttribute('aria-pressed', String(saved));
      wishlist.classList.toggle('btn-primary', saved);
      wishlist.classList.toggle('btn-outline-primary', !saved);
      if (label) label.textContent = saved ? 'In wishlist' : 'Add to wishlist';
    }

    try {
      renderWishlistState(localStorage.getItem(key) === '1');
    } catch (error) {
      showFeedback('Wishlist storage is unavailable in this browser.', true);
    }

    wishlist.addEventListener('click', function () {
      var next = !saved;
      try {
        localStorage.setItem(key, next ? '1' : '0');
        renderWishlistState(next);
        showFeedback(next ? 'Course added to your wishlist on this device.' : 'Course removed from your wishlist.', false);
      } catch (error) {
        showFeedback('Could not save your wishlist. Check your browser storage settings and try again.', true);
      }
    });
  }

  var wishlistPage = document.querySelector('[data-wishlist-page]');
  if (wishlistPage) {
    var wishlistItems = wishlistPage.querySelector('[data-wishlist-items]');
    var wishlistLoading = wishlistPage.querySelector('[data-wishlist-loading]');
    var wishlistError = wishlistPage.querySelector('[data-wishlist-error]');
    var wishlistEmpty = wishlistPage.querySelector('[data-wishlist-empty]');
    var wishlistCount = wishlistPage.querySelector('[data-wishlist-count]');
    var wishlistFeedback = wishlistPage.querySelector('[data-wishlist-feedback]');
    var wishlistPrefix = 'lms-wishlist-';

    function savedCourseIds() {
      var ids = [];
      for (var index = 0; index < localStorage.length; index += 1) {
        var storageKey = localStorage.key(index);
        if (!storageKey || !storageKey.startsWith(wishlistPrefix)) continue;
        var id = storageKey.slice(wishlistPrefix.length);
        if (localStorage.getItem(storageKey) === '1' && /^[1-9]\d*$/.test(id)) ids.push(id);
      }
      return Array.from(new Set(ids));
    }

    function makeElement(tag, className, text) {
      var element = document.createElement(tag);
      if (className) element.className = className;
      if (text !== undefined) element.textContent = text;
      return element;
    }

    function appendWishlistCourse(course) {
      var column = makeElement('div', 'col');
      column.dataset.wishlistCourse = String(course.id);
      var card = makeElement('article', 'card h-100');
      var imageLink = makeElement('a', 'ratio ratio-16x9 bg-body-secondary d-flex align-items-center justify-content-center');
      imageLink.href = course.url;
      if (course.image_url) {
        var image = makeElement('img', 'object-fit-cover');
        image.src = course.image_url;
        image.alt = course.title;
        image.loading = 'lazy';
        imageLink.appendChild(image);
      } else {
        imageLink.appendChild(makeElement('span', 'display-5 text-body-secondary d-flex align-items-center justify-content-center', course.title.slice(0, 1).toUpperCase()));
      }

      var body = makeElement('div', 'card-body d-flex flex-column');
      body.appendChild(makeElement('span', 'badge text-bg-secondary align-self-start mb-2', course.category));
      var heading = makeElement('h2', 'h5');
      var titleLink = makeElement('a', 'link-body-emphasis', course.title);
      titleLink.href = course.url;
      heading.appendChild(titleLink);
      body.appendChild(heading);
      if (course.description) body.appendChild(makeElement('p', 'text-body-secondary', course.description));
      body.appendChild(makeElement('p', 'small', course.instructor));
      body.appendChild(makeElement('strong', 'mb-3', course.price));

      var actions = makeElement('div', 'mt-auto d-flex flex-wrap gap-2');
      var viewLink = makeElement('a', 'btn btn-primary');
      viewLink.href = course.url;
      viewLink.textContent = 'View course';
      var removeButton = makeElement('button', 'btn btn-outline-secondary');
      removeButton.type = 'button';
      removeButton.dataset.wishlistRemove = String(course.id);
      removeButton.setAttribute('aria-label', 'Remove ' + course.title + ' from wishlist');
      removeButton.textContent = 'Remove';
      actions.appendChild(viewLink);
      actions.appendChild(removeButton);
      body.appendChild(actions);
      card.appendChild(imageLink);
      card.appendChild(body);
      column.appendChild(card);
      wishlistItems.appendChild(column);
    }

    function setWishlistError(message) {
      wishlistLoading.classList.add('d-none');
      wishlistEmpty.classList.add('d-none');
      wishlistError.textContent = message;
      wishlistError.classList.remove('d-none');
    }

    wishlistItems.addEventListener('click', function (event) {
      var button = event.target.closest('[data-wishlist-remove]');
      if (!button) return;
      try {
        localStorage.setItem(wishlistPrefix + button.dataset.wishlistRemove, '0');
        button.closest('[data-wishlist-course]').remove();
        var remaining = wishlistItems.querySelectorAll('[data-wishlist-course]').length;
        wishlistCount.textContent = remaining + (remaining === 1 ? ' saved course' : ' saved courses');
        wishlistFeedback.textContent = 'Course removed from your wishlist.';
        wishlistFeedback.classList.remove('d-none');
        if (remaining === 0) wishlistEmpty.classList.remove('d-none');
      } catch (error) {
        setWishlistError('Could not update your wishlist. Check your browser storage settings and try again.');
      }
    });

    try {
      var savedIds = savedCourseIds();
      if (savedIds.length === 0) {
        wishlistLoading.classList.add('d-none');
        wishlistEmpty.classList.remove('d-none');
        wishlistCount.textContent = '0 saved courses';
      } else {
        var batches = [];
        for (var start = 0; start < savedIds.length; start += 100) {
          batches.push(savedIds.slice(start, start + 100));
        }
        Promise.all(batches.map(function (batch) {
          var endpoint = new URL(wishlistPage.dataset.wishlistEndpoint, window.location.href);
          endpoint.searchParams.set('ids', batch.join(','));
          return fetch(endpoint.toString(), { headers: { Accept: 'application/json' } }).then(function (response) {
            return response.json().then(function (data) {
              if (!response.ok) throw new Error(data.message || 'Could not load saved courses.');
              if (!Array.isArray(data.courses)) throw new Error('The saved courses response was invalid.');
              return data.courses;
            });
          });
        })).then(function (results) {
          var courses = results.reduce(function (all, batch) { return all.concat(batch); }, []);
          var order = new Map(savedIds.map(function (id, index) { return [id, index]; }));
          courses.sort(function (a, b) { return order.get(String(a.id)) - order.get(String(b.id)); });
          courses.forEach(appendWishlistCourse);
          wishlistLoading.classList.add('d-none');
          wishlistCount.textContent = courses.length + (courses.length === 1 ? ' saved course' : ' saved courses');
          if (courses.length === 0) wishlistEmpty.classList.remove('d-none');
        }).catch(function (error) {
          setWishlistError(error.message || 'Could not load your wishlist. Please try again.');
        });
      }
    } catch (error) {
      setWishlistError('Could not read your wishlist. Check your browser storage settings and try again.');
    }
  }

  var share = document.querySelector('.lms-share');
  var shareFallback = document.querySelector('[data-share-fallback]');
  var shareUrlInput = document.querySelector('[data-share-url]');
  var copyShare = document.querySelector('[data-copy-share]');

  function showShareFallback(url) {
    if (!shareFallback || !shareUrlInput) {
      showFeedback('Unable to share this course link in your browser.', true);
      return;
    }
    shareUrlInput.value = url;
    shareFallback.classList.remove('d-none');
    shareUrlInput.focus();
    shareUrlInput.select();
    showFeedback('Select and copy the course link below.', false);
  }

  async function copyLink(url) {
    if (navigator.clipboard && window.isSecureContext) {
      try {
        await navigator.clipboard.writeText(url);
        showFeedback('Course link copied to clipboard.', false);
        return;
      } catch (error) {
        showShareFallback(url);
        return;
      }
    }
    showShareFallback(url);
  }

  if (share) {
    share.addEventListener('click', async function () {
      var url = new URL(share.dataset.share, window.location.href).toString();
      if (navigator.share) {
        try {
          await navigator.share({ title: document.title, url: url });
          showFeedback('Course link shared.', false);
          return;
        } catch (error) {
          if (error && error.name === 'AbortError') return;
        }
      }
      await copyLink(url);
    });
  }

  if (copyShare && shareUrlInput) {
    copyShare.addEventListener('click', function () {
      copyLink(shareUrlInput.value);
    });
  }
})();
