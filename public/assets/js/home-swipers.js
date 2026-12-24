(function () {
  if (!window.Swiper) return;

  document.querySelectorAll('[data-home-swiper]').forEach(function (slider) {
    var desktopSlides = Number(slider.dataset.desktopSlides) || 3;
    var pagination = slider.querySelector('.swiper-pagination');
    var previous = slider.querySelector('[data-swiper-prev]');
    var next = slider.querySelector('[data-swiper-next]');

    new window.Swiper(slider, {
      slidesPerView: 1.12,
      spaceBetween: 16,
      grabCursor: true,
      watchOverflow: true,
      keyboard: {
        enabled: true,
        onlyInViewport: true
      },
      a11y: {
        prevSlideMessage: 'Previous slide',
        nextSlideMessage: 'Next slide',
        paginationBulletMessage: 'Go to slide {{index}}'
      },
      pagination: {
        el: pagination,
        clickable: true
      },
      navigation: {
        prevEl: previous,
        nextEl: next
      },
      breakpoints: {
        576: {
          slidesPerView: 2,
          spaceBetween: 16
        },
        992: {
          slidesPerView: Math.min(3, desktopSlides),
          spaceBetween: 20
        },
        1200: {
          slidesPerView: desktopSlides,
          spaceBetween: 20
        }
      }
    });
  });
})();
