(() => {
  'use strict';

  const canvas = document.getElementById('stageCanvas');
  if (!canvas) return;

  const ctx = canvas.getContext('2d');
  if (!ctx) return;

  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const PALETTE = {
    violet: [155, 81, 208],
    purple: [123, 59, 181],
    pink: [228, 91, 175],
  };

  const BEAMS = [
    { x: 0.12, tilt: -0.17, spread: 0.11, color: PALETTE.violet, alpha: 0.16, speed: 0.31 },
    { x: 0.38, tilt: 0.05, spread: 0.14, color: PALETTE.purple, alpha: 0.13, speed: 0.24 },
    { x: 0.64, tilt: -0.06, spread: 0.12, color: PALETTE.pink, alpha: 0.12, speed: 0.28 },
    { x: 0.86, tilt: 0.16, spread: 0.1, color: PALETTE.violet, alpha: 0.14, speed: 0.22 },
  ];

  let width = 0;
  let height = 0;
  let dpr = 1;
  let particles = [];
  let frameId = null;
  let elapsed = 0;
  let previous = 0;
  let inView = true;
  let resizeTimer = null;

  const random = (min, max) => min + Math.random() * (max - min);
  const rgba = (color, alpha) => `rgba(${color[0]}, ${color[1]}, ${color[2]}, ${alpha})`;

  const buildParticles = () => {
    const count = width < 640 ? 24 : 56;
    particles = Array.from({ length: count }, () => ({
      x: random(0, width),
      y: random(0, height),
      radius: random(0.6, 1.9),
      rise: random(5, 16),
      drift: random(-5, 5),
      alpha: random(0.14, 0.4),
      phase: random(0, Math.PI * 2),
      color: Math.random() > 0.72 ? PALETTE.pink : PALETTE.violet,
    }));
  };

  const sizeCanvas = () => {
    const rect = canvas.getBoundingClientRect();
    width = Math.max(1, Math.round(rect.width));
    height = Math.max(1, Math.round(rect.height));
    dpr = Math.min(window.devicePixelRatio || 1, 1.5);
    canvas.width = Math.round(width * dpr);
    canvas.height = Math.round(height * dpr);
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    buildParticles();
  };

  const drawHaze = () => {
    const radius = Math.max(width, height) * 0.62;
    const glow = ctx.createRadialGradient(width * 0.5, height * 0.94, 0, width * 0.5, height * 0.94, radius);
    glow.addColorStop(0, rgba(PALETTE.purple, 0.14));
    glow.addColorStop(0.55, rgba(PALETTE.violet, 0.05));
    glow.addColorStop(1, rgba(PALETTE.violet, 0));
    ctx.fillStyle = glow;
    ctx.fillRect(0, 0, width, height);
  };

  const drawBeam = (beam, time) => {
    const apexX = beam.x * width + Math.sin(time * beam.speed + beam.x * 9) * width * 0.05;
    const apexY = -height * 0.1;
    const length = height * 1.25;
    const tilt = beam.tilt + Math.sin(time * beam.speed * 0.7 + beam.x * 5) * 0.07;
    const baseX = apexX + Math.tan(tilt) * length;
    const halfWidth = Math.tan(beam.spread) * length;

    const gradient = ctx.createLinearGradient(apexX, apexY, baseX, apexY + length);
    gradient.addColorStop(0, rgba(beam.color, beam.alpha));
    gradient.addColorStop(0.5, rgba(beam.color, beam.alpha * 0.4));
    gradient.addColorStop(1, rgba(beam.color, 0));

    ctx.fillStyle = gradient;
    ctx.beginPath();
    ctx.moveTo(apexX - 5, apexY);
    ctx.lineTo(apexX + 5, apexY);
    ctx.lineTo(baseX + halfWidth, apexY + length);
    ctx.lineTo(baseX - halfWidth, apexY + length);
    ctx.closePath();
    ctx.fill();
  };

  const drawParticles = (delta) => {
    particles.forEach((particle) => {
      particle.y -= particle.rise * delta;
      particle.x += particle.drift * delta;

      if (particle.y < -8) {
        particle.y = height + 8;
        particle.x = random(0, width);
      }
      if (particle.x < -8) particle.x = width + 8;
      if (particle.x > width + 8) particle.x = -8;

      const twinkle = 0.65 + Math.sin(elapsed * 1.6 + particle.phase) * 0.35;
      ctx.fillStyle = rgba(particle.color, particle.alpha * twinkle);
      ctx.beginPath();
      ctx.arc(particle.x, particle.y, particle.radius, 0, Math.PI * 2);
      ctx.fill();
    });
  };

  const render = (delta) => {
    ctx.clearRect(0, 0, width, height);
    drawHaze();
    BEAMS.forEach((beam) => drawBeam(beam, elapsed));
    drawParticles(delta);
  };

  const stop = () => {
    if (frameId !== null) cancelAnimationFrame(frameId);
    frameId = null;
    previous = 0;
  };

  const tick = (now) => {
    frameId = requestAnimationFrame(tick);
    if (!previous) previous = now;
    const delta = Math.min(0.05, (now - previous) / 1000);
    previous = now;
    elapsed += delta;
    render(delta);
  };

  const start = () => {
    if (reduceMotion.matches) {
      render(0);
      return;
    }
    if (frameId !== null) return;
    frameId = requestAnimationFrame(tick);
  };

  const sync = () => {
    stop();
    if (!document.hidden && inView) {
      start();
    } else if (reduceMotion.matches) {
      render(0);
    }
  };

  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver((entries) => {
      inView = entries.some((entry) => entry.isIntersecting);
      sync();
    }, { threshold: 0 });
    observer.observe(canvas);
  }

  document.addEventListener('visibilitychange', sync);

  if (typeof reduceMotion.addEventListener === 'function') {
    reduceMotion.addEventListener('change', () => {
      sizeCanvas();
      sync();
    });
  }

  const scheduleResize = () => {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(() => {
      sizeCanvas();
      sync();
    }, 160);
  };

  window.addEventListener('resize', scheduleResize);

  if ('ResizeObserver' in window) {
    new ResizeObserver(scheduleResize).observe(canvas);
  }

  sizeCanvas();
  sync();
})();
