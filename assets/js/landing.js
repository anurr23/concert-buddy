(() => {
  'use strict';

  const canvas = document.getElementById('stageCanvas');
  if (!canvas) return;

  const ctx = canvas.getContext('2d');
  if (!ctx) return;

  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const BEAT_PERIOD = 60 / 124;
  const PALETTE = {
    violet: [155, 81, 208],
    purple: [123, 59, 181],
    pink: [228, 91, 175],
  };

  const BEAMS = [
    { x: 0.12, tilt: -0.18, spread: 0.13, color: PALETTE.violet, alpha: 0.2, speed: 0.52, phase: 0 },
    { x: 0.38, tilt: 0.05, spread: 0.17, color: PALETTE.purple, alpha: 0.16, speed: 0.44, phase: 1.7 },
    { x: 0.64, tilt: -0.06, spread: 0.15, color: PALETTE.pink, alpha: 0.15, speed: 0.49, phase: 3.1 },
    { x: 0.86, tilt: 0.17, spread: 0.12, color: PALETTE.violet, alpha: 0.18, speed: 0.4, phase: 4.6 },
  ];

  let width = 0;
  let height = 0;
  let dpr = 1;
  let particles = [];
  let bokeh = [];
  let crowd = [];
  let frameId = null;
  let elapsed = 0;
  let previous = 0;
  let inView = true;
  let resizeTimer = null;

  const random = (min, max) => min + Math.random() * (max - min);
  const rgba = (color, alpha) => `rgba(${color[0]}, ${color[1]}, ${color[2]}, ${alpha})`;
  const beatPulse = () => Math.pow(1 - (elapsed / BEAT_PERIOD) % 1, 4);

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

  const buildBokeh = () => {
    const count = width < 640 ? 5 : 10;
    bokeh = Array.from({ length: count }, () => {
      const radius = random(38, 112);
      const color = Math.random() > 0.55 ? PALETTE.pink : PALETTE.violet;
      const gradient = ctx.createRadialGradient(0, 0, 0, 0, 0, radius);
      gradient.addColorStop(0, rgba(color, 0.16));
      gradient.addColorStop(0.6, rgba(color, 0.07));
      gradient.addColorStop(1, rgba(color, 0));
      return {
        x: random(0, width),
        y: random(0, height),
        radius,
        vx: random(-6, 6),
        vy: random(-9, -2),
        alpha: random(0.5, 0.9),
        gradient,
      };
    });
  };

  const buildCrowd = () => {
    const count = width < 640 ? 32 : 72;
    crowd = Array.from({ length: count }, (_, index) => ({
      x: (index + random(0.1, 0.9)) * (width / count),
      baseY: height * random(0.86, 0.97),
      radius: random(1.4, 3),
      phase: (index / count) * Math.PI * 4 + random(0, 0.5),
      sway: random(4, 14),
      speed: random(1.8, 2.4),
      color: Math.random() > 0.6 ? PALETTE.pink : PALETTE.violet,
      alpha: random(0.3, 0.75),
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
    buildBokeh();
    buildCrowd();
  };

  const drawHaze = (beat) => {
    const radius = Math.max(width, height) * 0.62;
    const glow = ctx.createRadialGradient(width * 0.5, height * 0.94, 0, width * 0.5, height * 0.94, radius);
    glow.addColorStop(0, rgba(PALETTE.purple, 0.14 + beat * 0.07));
    glow.addColorStop(0.55, rgba(PALETTE.violet, 0.05 + beat * 0.03));
    glow.addColorStop(1, rgba(PALETTE.violet, 0));
    ctx.fillStyle = glow;
    ctx.fillRect(0, 0, width, height);
  };

  const drawFloorGlow = (beat) => {
    const glow = ctx.createLinearGradient(0, height * 0.8, 0, height);
    glow.addColorStop(0, rgba(PALETTE.violet, 0));
    glow.addColorStop(0.7, rgba(PALETTE.purple, 0.09 + beat * 0.05));
    glow.addColorStop(1, rgba(PALETTE.pink, 0.15 + beat * 0.07));
    ctx.fillStyle = glow;
    ctx.fillRect(0, height * 0.8, width, height * 0.2);
  };

  const drawBeam = (beam, time, beat) => {
    const apexX = beam.x * width
      + Math.sin(time * beam.speed + beam.phase) * width * 0.18;
    const apexY = -height * 0.1;
    const length = height * 1.35;
    const tilt = beam.tilt + Math.sin(time * beam.speed * 0.8 + beam.phase) * 0.16;
    const baseX = apexX + Math.tan(tilt) * length;
    const halfWidth = Math.tan(beam.spread) * length;
    const alpha = beam.alpha * (0.62 + beat * 0.75);

    const gradient = ctx.createLinearGradient(apexX, apexY, baseX, apexY + length);
    gradient.addColorStop(0, rgba(beam.color, alpha));
    gradient.addColorStop(0.5, rgba(beam.color, alpha * 0.42));
    gradient.addColorStop(1, rgba(beam.color, 0));

    ctx.fillStyle = gradient;
    ctx.beginPath();
    ctx.moveTo(apexX - 6, apexY);
    ctx.lineTo(apexX + 6, apexY);
    ctx.lineTo(baseX + halfWidth, apexY + length);
    ctx.lineTo(baseX - halfWidth, apexY + length);
    ctx.closePath();
    ctx.fill();
  };

  const drawBokeh = (delta, beat) => {
    bokeh.forEach((orb) => {
      orb.x += orb.vx * delta;
      orb.y += orb.vy * delta;

      if (orb.y < -orb.radius) {
        orb.y = height + orb.radius;
        orb.x = random(0, width);
      }
      if (orb.x < -orb.radius) orb.x = width + orb.radius;
      if (orb.x > width + orb.radius) orb.x = -orb.radius;

      ctx.save();
      ctx.translate(orb.x, orb.y);
      ctx.globalAlpha = orb.alpha * (0.65 + beat * 0.35);
      ctx.fillStyle = orb.gradient;
      ctx.beginPath();
      ctx.arc(0, 0, orb.radius, 0, Math.PI * 2);
      ctx.fill();
      ctx.restore();
    });
  };

  const drawParticles = (delta, beat) => {
    particles.forEach((particle) => {
      particle.y -= particle.rise * delta;
      particle.x += particle.drift * delta;

      if (particle.y < -8) {
        particle.y = height + 8;
        particle.x = random(0, width);
      }
      if (particle.x < -8) particle.x = width + 8;
      if (particle.x > width + 8) particle.x = -8;

      const twinkle = 0.6 + Math.sin(elapsed * 1.6 + particle.phase) * 0.4;
      ctx.fillStyle = rgba(particle.color, particle.alpha * twinkle * (0.85 + beat * 0.5));
      ctx.beginPath();
      ctx.arc(particle.x, particle.y, particle.radius, 0, Math.PI * 2);
      ctx.fill();
    });
  };

  const drawCrowd = (beat) => {
    crowd.forEach((dot, index) => {
      const wave = Math.pow(Math.max(0, Math.sin(elapsed * dot.speed + dot.phase)), 2);
      const x = dot.x + Math.sin(elapsed * 0.9 + dot.phase) * dot.sway;
      const y = dot.baseY - wave * 6;
      const alpha = Math.min(1, dot.alpha * (0.22 + wave * 0.78) * (0.8 + beat * 0.55));

      ctx.fillStyle = rgba(dot.color, alpha);
      ctx.beginPath();
      ctx.arc(x, y, dot.radius, 0, Math.PI * 2);
      ctx.fill();

      if (index % 4 === 0) {
        ctx.fillStyle = rgba(dot.color, alpha * 0.22);
        ctx.beginPath();
        ctx.arc(x, y, dot.radius * 6, 0, Math.PI * 2);
        ctx.fill();
      }
    });
  };

  const render = (delta) => {
    const beat = beatPulse();
    ctx.clearRect(0, 0, width, height);

    drawHaze(beat);

    ctx.globalCompositeOperation = 'lighter';
    BEAMS.forEach((beam) => drawBeam(beam, elapsed, beat));
    drawBokeh(delta, beat);
    drawParticles(delta, beat);
    drawCrowd(beat);
    drawFloorGlow(beat);
    ctx.globalCompositeOperation = 'source-over';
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
      elapsed = BEAT_PERIOD * 0.5;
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
