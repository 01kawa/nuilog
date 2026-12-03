// 画像ビューア (X風・全画面 / 同じポスト内だけを移動 / 表示用画像は前後だけ先読み)
document.addEventListener('DOMContentLoaded', () => {
  const viewer = document.getElementById('viewer');
  if (!viewer) return;
  const img = document.getElementById('viewer-img'),
        count = document.getElementById('viewer-count'),
        meta = document.getElementById('viewer-meta'),
        detail = document.getElementById('viewer-detail'),
        prevB = document.getElementById('viewer-prev'),
        nextB = document.getElementById('viewer-next');
  const groups = {};
  document.querySelectorAll('.viewer-data').forEach(el => {
    try { groups[el.dataset.group] = JSON.parse(el.textContent); } catch(e) {}
  });
  let cur = null, idx = 0, token = 0;
  function render() {
    const photos = cur.photos, ph = photos[idx];
    const my = ++token;
    img.src = ph.t; // まずサムネイルを大きく見せて待ち時間を消す
    const full = new Image();
    full.onload = () => { if (my === token) img.src = ph.f; };
    full.src = ph.f;
    [idx - 1, idx + 1].forEach(j => { if (photos[j]) { const p = new Image(); p.src = photos[j].f; } });
    count.textContent = (idx + 1) + ' / ' + photos.length;
    meta.textContent = '📷 ' + cur.shoot + (cur.place ? '　📍 ' + cur.place : '');
    detail.href = cur.url;
    prevB.style.visibility = idx > 0 ? 'visible' : 'hidden';
    nextB.style.visibility = idx < photos.length - 1 ? 'visible' : 'hidden';
  }
  function open(group, index) {
    if (!groups[group]) return;
    cur = groups[group]; idx = Math.max(0, Math.min(index || 0, cur.photos.length - 1));
    viewer.hidden = false; document.body.style.overflow = 'hidden'; render();
  }
  function close() { viewer.hidden = true; document.body.style.overflow = ''; }
  function move(d) { const n = idx + d; if (cur && n >= 0 && n < cur.photos.length) { idx = n; render(); } }
  document.addEventListener('click', e => {
    const b = e.target.closest('.viewer-open');
    if (b) open(b.dataset.group, parseInt(b.dataset.index || '0', 10));
  });
  document.getElementById('viewer-close').addEventListener('click', close);
  prevB.addEventListener('click', () => move(-1));
  nextB.addEventListener('click', () => move(1));
  viewer.addEventListener('click', e => { if (e.target === viewer) close(); });
  document.addEventListener('keydown', e => {
    if (viewer.hidden) return;
    if (e.key === 'Escape') close();
    if (e.key === 'ArrowLeft') move(-1);
    if (e.key === 'ArrowRight') move(1);
  });
  let sx = null, sy = null;
  viewer.addEventListener('touchstart', e => { sx = e.touches[0].clientX; sy = e.touches[0].clientY; }, {passive: true});
  viewer.addEventListener('touchend', e => {
    if (sx === null) return;
    const dx = e.changedTouches[0].clientX - sx, dy = e.changedTouches[0].clientY - sy;
    if (Math.abs(dx) > 48 && Math.abs(dx) > Math.abs(dy)) move(dx < 0 ? 1 : -1);
    sx = null;
  }, {passive: true});
});

// エリア候補サジェスト (OpenStreetMap Nominatim / APIキー不要・海外対応)
// EXIFは使わない。場所は候補選択か緯度経度の手入力で決める
document.addEventListener('DOMContentLoaded', () => {
  const loc = document.getElementById('location_name');
  if (!loc) return;
  const box = document.getElementById('loc-suggest'), lat = document.getElementById('lat'), lng = document.getElementById('lng');
  let timer = null;
  loc.addEventListener('input', () => {
    clearTimeout(timer);
    const q = loc.value.trim(); if (q.length < 2) { box.innerHTML=''; return; }
    timer = setTimeout(async () => {
      try {
        const r = await fetch('https://nominatim.openstreetmap.org/search?format=json&limit=6&accept-language=ja&q=' + encodeURIComponent(q));
        const items = await r.json();
        box.innerHTML = '';
        items.forEach(it => {
          const b = document.createElement('button'); b.type='button'; b.textContent = it.display_name;
          b.onclick = () => { loc.value = it.display_name; if(lat) lat.value = it.lat; if(lng) lng.value = it.lon; box.innerHTML=''; };
          box.appendChild(b);
        });
      } catch(e) {}
    }, 350);
  });
});
