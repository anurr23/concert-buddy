(() => {
  'use strict';

  const root = document.querySelector('[data-venue-3d]');
  const dataNode = document.querySelector('[data-venue-data]');
  const panel2d = document.querySelector('[data-map-2d]');
  const panel3d = document.querySelector('[data-map-3d]');
  const modeButtons = Array.from(document.querySelectorAll('[data-map-mode]'));

  if (!root || !dataNode || !panel2d || !panel3d) return;

  const toggle3d = document.querySelector('[data-map-3d-toggle]');
  const note3d = document.querySelector('[data-map-3d-note]');
  const loading = root.querySelector('[data-venue-loading]');
  const errorBox = root.querySelector('[data-venue-error]');
  const labelsRoot = root.querySelector('[data-venue-labels]');
  const canvasHost = root.querySelector('[data-venue-canvas]');
  const resetButton = root.querySelector('[data-venue-reset]');
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

  const disable3d = (message) => {
    if (toggle3d) {
      toggle3d.classList.remove('hidden');
      toggle3d.disabled = true;
      toggle3d.classList.add('opacity-50', 'cursor-not-allowed');
      toggle3d.setAttribute('title', message);
    }
    if (note3d) {
      note3d.textContent = message;
      note3d.classList.remove('hidden');
    }
  };

  const supportsWebGL = () => {
    try {
      const test = document.createElement('canvas');
      return Boolean(window.WebGLRenderingContext && (test.getContext('webgl2') || test.getContext('webgl')));
    } catch (error) {
      return false;
    }
  };

  if (!supportsWebGL()) {
    disable3d('Mode 3D butuh WebGL. Aktifkan hardware acceleration di browser.');
    return;
  }

  let data;
  try {
    data = JSON.parse(dataNode.textContent || '{}');
  } catch (error) {
    disable3d('Data peta 3D tidak valid.');
    return;
  }

  if (!Array.isArray(data.zones) || !data.zones.length) {
    disable3d('Peta 3D belum tersedia untuk event ini.');
    return;
  }

  const ZONE_HEIGHTS = {
    stage: 9,
    gate: 4.2,
    seating: 2.4,
    facility: 3,
    meetup: 1.4,
    merch: 3.2,
    food: 3.2,
    medical: 3,
  };
  const SEAT_COLORS = [0x34d399, 0xfbbf24, 0x94a3b8, 0xfb7185];
  const LABEL_LIFT = 1.4;
  const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

  let THREE = null;
  let renderer = null;
  let scene = null;
  let camera = null;
  let canvas = null;
  let raycaster = null;
  let pointer = null;
  let zones = [];
  const labelEls = new Map();

  const view = { azimuth: 0, polar: 0.9, distance: 150 };
  const target = { x: 0, y: 2, z: 0 };
  const pointers = new Map();

  let drag = null;
  let pinchStart = 0;
  let active = false;
  let initialized = false;
  let frame = null;

  const setModeButtons = (mode) => {
    modeButtons.forEach((button) => {
      button.setAttribute('aria-pressed', button.dataset.mapMode === mode ? 'true' : 'false');
    });
  };

  const requestRender = () => {
    if (!initialized || !active || frame !== null) return;
    frame = window.requestAnimationFrame(() => {
      frame = null;
      renderer.render(scene, camera);
      updateLabels();
    });
  };

  const updateCamera = () => {
    const sin = Math.sin(view.polar);
    camera.position.set(
      target.x + view.distance * sin * Math.sin(view.azimuth),
      target.y + view.distance * Math.cos(view.polar),
      target.z + view.distance * sin * Math.cos(view.azimuth)
    );
    camera.lookAt(target.x, target.y, target.z);
    requestRender();
  };

  const resize = () => {
    if (!initialized) return;
    const rect = root.getBoundingClientRect();
    const width = Math.max(1, Math.round(rect.width));
    const height = Math.max(1, Math.round(rect.height));
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.75));
    renderer.setSize(width, height, false);
    camera.aspect = width / height;
    camera.updateProjectionMatrix();
    requestRender();
  };

  const addLabel = (zone, height) => {
    const label = document.createElement('button');
    label.type = 'button';
    label.className = 'venue-3d-label';
    label.textContent = zone.name;
    label.dataset.zoneId = String(zone.id);
    label.dataset.zoneType = zone.type;
    label.style.visibility = 'hidden';
    label.addEventListener('click', (event) => {
      event.stopPropagation();
      selectZone(zone.id);
    });
    labelsRoot.appendChild(label);
    labelEls.set(zone.id, label);
    label.dataset.lift = String(height + LABEL_LIFT);
  };

  const updateLabels = () => {
    const viewWidth = root.clientWidth;
    const viewHeight = root.clientHeight;
    const compact = viewWidth < 420;
    const point = new THREE.Vector3();
    const placed = [];

    zones.forEach(({ zone, height: zoneHeight }) => {
      const label = labelEls.get(zone.id);
      if (!label) return;

      const keepOnCompact = zone.type === 'stage' || zone.type === 'seating';

      point
        .set(zone.x + zone.w / 2 - 50, zoneHeight + LABEL_LIFT, zone.y + zone.h / 2 - 50)
        .project(camera);

      const visible = point.z < 1 && (!compact || keepOnCompact);
      label.style.display = visible ? '' : 'none';
      if (!visible) return;

      const labelWidth = label.offsetWidth;
      const labelHeight = label.offsetHeight;
      const halfWidth = labelWidth / 2 + 4;
      const halfHeight = labelHeight / 2 + 4;
      const x = Math.min(viewWidth - halfWidth, Math.max(halfWidth, ((point.x + 1) / 2) * viewWidth));
      let y = ((1 - point.y) / 2) * viewHeight;

      for (let attempt = 0; attempt < 8; attempt += 1) {
        const clash = placed.some((box) => (
          Math.abs(box.x - x) < (box.width + labelWidth) / 2 + 3
          && Math.abs(box.y - y) < (box.height + labelHeight) / 2 + 3
        ));
        if (!clash) break;
        y += labelHeight + 3;
      }

      y = Math.min(viewHeight - halfHeight, Math.max(halfHeight, y));
      placed.push({ x, y, width: labelWidth, height: labelHeight });

      label.style.transform = `translate3d(${x}px, ${y}px, 0) translate(-50%, -50%)`;
      label.style.visibility = 'visible';
    });
  };

  const addSeats = (zone, zoneHeight) => {
    const seats = data.seats?.[zone.id] ?? data.seats?.[String(zone.id)];
    if (!Array.isArray(seats) || !seats.length) return;

    const rows = new Map();
    seats.forEach((seat) => {
      const [row, , status] = seat;
      if (!rows.has(row)) rows.set(row, []);
      rows.get(row).push(status);
    });

    const rowEntries = Array.from(rows.values());
    const maxPerRow = rowEntries.reduce((max, row) => Math.max(max, row.length), 1);
    const cell = Math.min(
      (zone.w * 0.9) / maxPerRow,
      (zone.h * 0.7) / Math.max(1, rowEntries.length),
      1.6
    );
    const size = Math.max(0.34, cell * 0.66);
    const geometry = new THREE.BoxGeometry(size, size * 0.5, size);
    const material = new THREE.MeshStandardMaterial({ roughness: 0.5, metalness: 0.1 });
    const mesh = new THREE.InstancedMesh(geometry, material, seats.length);
    const matrix = new THREE.Matrix4();
    const color = new THREE.Color();

    const centerX = zone.x + zone.w / 2 - 50;
    const centerZ = zone.y + zone.h / 2 - 50;
    const topY = zoneHeight + size * 0.28 + 0.03;
    let index = 0;

    rowEntries.forEach((row, rowIndex) => {
      const offsetZ = (rowIndex - (row.length - 1) / 2) * cell;
      row.forEach((status, seatIndex) => {
        const offsetX = (seatIndex - (row.length - 1) / 2) * cell;
        matrix.makeTranslation(centerX + offsetX, topY, centerZ + offsetZ);
        mesh.setMatrixAt(index, matrix);
        mesh.setColorAt(index, color.setHex(SEAT_COLORS[status] ?? SEAT_COLORS[0]));
        index += 1;
      });
    });

    mesh.instanceMatrix.needsUpdate = true;
    if (mesh.instanceColor) mesh.instanceColor.needsUpdate = true;
    mesh.frustumCulled = false;
    scene.add(mesh);
  };

  const build = () => {
    canvasHost.innerHTML = '';
    labelsRoot.innerHTML = '';
    zones.length = 0;
    labelEls.clear();

    canvas = document.createElement('canvas');
    canvas.className = 'block h-full w-full';
    canvas.tabIndex = 0;
    canvas.setAttribute('aria-label', 'Peta venue 3D. Seret untuk memutar, scroll untuk zoom.');
    canvasHost.appendChild(canvas);

    renderer = new THREE.WebGLRenderer({ canvas, antialias: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.75));

    scene = new THREE.Scene();
    scene.background = new THREE.Color('#140b24');
    scene.fog = new THREE.Fog('#140b24', 190, 340);

    camera = new THREE.PerspectiveCamera(42, 1, 0.5, 600);
    raycaster = new THREE.Raycaster();
    pointer = new THREE.Vector2();

    scene.add(new THREE.HemisphereLight(0xd9b8ff, 0x241536, 1.15));

    const keyLight = new THREE.DirectionalLight(0xffffff, 1.45);
    keyLight.position.set(45, 95, 65);
    scene.add(keyLight);

    const pinkLight = new THREE.DirectionalLight(0xe45baf, 0.55);
    pinkLight.position.set(-70, 45, -60);
    scene.add(pinkLight);

    const floor = new THREE.Mesh(
      new THREE.BoxGeometry(104, 1.2, 104),
      new THREE.MeshStandardMaterial({ color: 0x1d1030, roughness: 0.85, metalness: 0.15 })
    );
    floor.position.y = -0.6;
    scene.add(floor);

    const grid = new THREE.GridHelper(100, 20, 0x7b3bb5, 0x3d1c5f);
    grid.position.y = 0.015;
    grid.material.transparent = true;
    grid.material.opacity = 0.32;
    scene.add(grid);

    const edgeMaterial = new THREE.LineBasicMaterial({
      color: 0xffffff,
      transparent: true,
      opacity: 0.24,
    });

    data.zones.forEach((zone) => {
      const height = ZONE_HEIGHTS[zone.type] ?? 2.5;
      const color = new THREE.Color(zone.color || '#9B51D0');
      if (color.r + color.g + color.b < 0.65) {
        color.lerp(new THREE.Color('#9B51D0'), 0.5);
      }

      const geometry = new THREE.BoxGeometry(zone.w, height, zone.h);
      const material = new THREE.MeshStandardMaterial({
        color,
        roughness: 0.45,
        metalness: 0.18,
        emissive: color,
        emissiveIntensity: 0.1,
      });
      const mesh = new THREE.Mesh(geometry, material);
      mesh.position.set(zone.x + zone.w / 2 - 50, height / 2, zone.y + zone.h / 2 - 50);
      mesh.userData.zoneId = zone.id;
      scene.add(mesh);

      const edges = new THREE.LineSegments(new THREE.EdgesGeometry(geometry), edgeMaterial);
      edges.position.copy(mesh.position);
      scene.add(edges);

      zones.push({ zone, mesh, material, height });
      addLabel(zone, height);
      addSeats(zone, height);
    });

    bindControls();
    updateCamera();
  };

  const pickZone = (clientX, clientY) => {
    const rect = canvas.getBoundingClientRect();
    pointer.set(
      ((clientX - rect.left) / rect.width) * 2 - 1,
      -((clientY - rect.top) / rect.height) * 2 + 1
    );
    raycaster.setFromCamera(pointer, camera);
    const hits = raycaster.intersectObjects(zones.map((entry) => entry.mesh), false);
    return hits.length ? hits[0].object.userData.zoneId : null;
  };

  function selectZone(zoneId) {
    zones.forEach(({ zone, material }) => {
      material.emissiveIntensity = zone.id === zoneId ? 0.55 : 0.1;
    });
    labelEls.forEach((label, id) => {
      if (id === zoneId) {
        label.dataset.active = 'true';
      } else {
        delete label.dataset.active;
      }
    });
    requestRender();

    const targetEl = document.getElementById(`zone-${zoneId}`);
    if (!targetEl) return;

    targetEl.scrollIntoView({
      behavior: reduceMotion.matches ? 'auto' : 'smooth',
      block: 'center',
    });

    const body = targetEl.querySelector('[id^="zone-body-"]');
    if (body) body.classList.remove('hidden');
  }

  const bindControls = () => {
    canvas.addEventListener('pointerdown', (event) => {
      canvas.setPointerCapture?.(event.pointerId);
      pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });

      if (pointers.size === 1) {
        drag = { moved: 0 };
        canvas.style.cursor = 'grabbing';
      } else if (pointers.size === 2) {
        const [first, second] = Array.from(pointers.values());
        pinchStart = Math.hypot(first.x - second.x, first.y - second.y);
      }
    });

    canvas.addEventListener('pointermove', (event) => {
      const previous = pointers.get(event.pointerId);
      if (!previous) {
        if (!pointers.size) {
          canvas.style.cursor = pickZone(event.clientX, event.clientY) ? 'pointer' : 'grab';
        }
        return;
      }

      pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });

      if (pointers.size === 2) {
        const [first, second] = Array.from(pointers.values());
        const distance = Math.hypot(first.x - second.x, first.y - second.y);
        if (pinchStart > 0 && distance > 0) {
          view.distance = clamp(view.distance * (pinchStart / distance), 70, 240);
          updateCamera();
        }
        pinchStart = distance;
        return;
      }

      if (!drag) return;

      const deltaX = event.clientX - previous.x;
      const deltaY = event.clientY - previous.y;
      drag.moved += Math.abs(deltaX) + Math.abs(deltaY);
      view.azimuth -= deltaX * 0.006;
      view.polar = clamp(view.polar - deltaY * 0.005, 0.28, 1.25);
      updateCamera();
    });

    const endPointer = (event) => {
      pointers.delete(event.pointerId);

      if (!pointers.size) {
        const wasDrag = drag && drag.moved > 6;
        drag = null;
        pinchStart = 0;
        canvas.style.cursor = 'grab';
        if (!wasDrag) {
          const zoneId = pickZone(event.clientX, event.clientY);
          if (zoneId) selectZone(zoneId);
        }
      } else if (pointers.size === 1) {
        drag = { moved: 0 };
        pinchStart = 0;
      }
    };

    canvas.addEventListener('pointerup', endPointer);
    canvas.addEventListener('pointercancel', endPointer);

    canvas.addEventListener('wheel', (event) => {
      event.preventDefault();
      view.distance = clamp(view.distance * (1 + event.deltaY * 0.0012), 70, 240);
      updateCamera();
    }, { passive: false });

    canvas.addEventListener('keydown', (event) => {
      const step = 0.08;
      if (event.key === 'ArrowLeft') view.azimuth += step;
      else if (event.key === 'ArrowRight') view.azimuth -= step;
      else if (event.key === 'ArrowUp') view.polar = clamp(view.polar - step, 0.28, 1.25);
      else if (event.key === 'ArrowDown') view.polar = clamp(view.polar + step, 0.28, 1.25);
      else if (event.key === '+' || event.key === '=') view.distance = clamp(view.distance - 8, 70, 240);
      else if (event.key === '-') view.distance = clamp(view.distance + 8, 70, 240);
      else return;

      event.preventDefault();
      updateCamera();
    });

    resetButton?.addEventListener('click', () => {
      view.azimuth = 0;
      view.polar = 0.9;
      view.distance = 150;
      updateCamera();
    });
  };

  const init = async () => {
    if (initialized) return true;

    loading?.classList.remove('hidden');

    try {
      THREE = await import(root.dataset.threeUrl);
      build();
      initialized = true;
      resize();
      loading?.classList.add('hidden');
      return true;
    } catch (error) {
      loading?.classList.add('hidden');
      if (errorBox) {
        errorBox.style.display = 'grid';
      }
      return false;
    }
  };

  const setMode = async (mode) => {
    if (mode === '3d') {
      panel3d.classList.remove('hidden');
      panel2d.classList.add('hidden');

      const ready = await init();
      if (!ready) {
        panel3d.classList.add('hidden');
        panel2d.classList.remove('hidden');
        setModeButtons('2d');
        return;
      }

      active = true;
      setModeButtons('3d');
      resize();
      requestRender();
      canvas.focus({ preventScroll: true });
      return;
    }

    active = false;
    panel3d.classList.add('hidden');
    panel2d.classList.remove('hidden');
    setModeButtons('2d');
  };

  modeButtons.forEach((button) => {
    button.addEventListener('click', () => setMode(button.dataset.mapMode));
  });

  toggle3d?.classList.remove('hidden');

  if ('ResizeObserver' in window) {
    new ResizeObserver(resize).observe(root);
  }
  window.addEventListener('resize', resize);
})();
