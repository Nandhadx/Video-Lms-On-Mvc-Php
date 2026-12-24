(function () {
  var hero = document.querySelector('[data-home-hero]');
  if (!hero || !window.gsap || !window.ScrollTrigger) return;
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  window.gsap.registerPlugin(window.ScrollTrigger);

  var entrance = window.gsap.timeline();
  entrance.from(hero.querySelectorAll('[data-hero-item]'), {
    autoAlpha: 0,
    y: 24,
    duration: 0.7,
    stagger: 0.12,
    ease: 'power2.out'
  });
  entrance.from(hero.querySelector('[data-hero-card]'), {
    autoAlpha: 0,
    y: 28,
    duration: 0.75,
    ease: 'power2.out'
  }, '-=0.4');

  document.querySelectorAll('[data-scroll-reveal]').forEach(function (section) {
    var items = section.querySelectorAll('[data-reveal-item]');
    if (!items.length) items = [section];

    window.gsap.from(items, {
      autoAlpha: 0,
      y: 24,
      duration: 0.65,
      stagger: 0.08,
      ease: 'power2.out',
      scrollTrigger: {
        trigger: section,
        start: 'top 86%',
        once: true
      }
    });
  });
})();
