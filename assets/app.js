'use strict';
let data = null, csrf = '', isAdmin = false, hunger = 'medium', activeMission = null, currentRestaurant = null, selectedStar = 5;
const $ = s => document.querySelector(s);
const $$ = s => document.querySelectorAll(s);
const em = {麵食:'🍜', 便當:'🍱', 飯類:'🍛', 輕食:'🥗', 早午餐:'🥪', 火鍋:'🍲', 小吃:'🥟'};
const escapeHtml = s => String(s ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
const money = n => `NT$ ${n}`;

function alertMsg(msg) {
  const el = $('#alert');
  el.textContent = msg;
  el.classList.remove('hidden');
  window.scrollTo({top: 0, behavior: 'smooth'});
}
function hideAlert() { $('#alert').classList.add('hidden'); }

async function api(action = 'bootstrap', payload) {
  const options = payload === undefined
    ? {method: 'GET'}
    : {method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf}, body: JSON.stringify(payload)};
  let res;
  try {
    res = await fetch(`api/index.php?action=${encodeURIComponent(action)}`, options);
  } catch (e) {
    throw Error('無法連上伺服器，請確認 Apache 和 MySQL 已啟動。');
  }
  let j;
  try {
    j = await res.json();
  } catch (e) {
    throw Error('伺服器沒有回傳 JSON；請確認 PHP 設定。');
  }
  if (!res.ok || !j.ok) throw Error(j.error || '發生未知錯誤');
  return j;
}

function navigate(panel) {
  $$('.panel').forEach(el => el.classList.toggle('active', el.id === `panel-${panel}`));
  $$('.nav').forEach(el => el.classList.toggle('selected', el.dataset.panel === panel));
  hideAlert();
  window.scrollTo({top: 0, behavior: 'smooth'});
}

function missionMatches(r, m) {
  if (!m) return true;
  switch (m.kind) {
    case 'new': return !data.visited_ids.includes(Number(r.id));
    case 'budget': return Number(r.price) <= Number(m.target);
    case 'walk': return Number(r.walking_minutes) >= Number(m.target);
    case 'category': return r.category === m.target;
    case 'revisit': return data.visited_ids.includes(Number(r.id));
    default: return true;
  }
}

function filtered() {
  if (!data) return [];
  let maxPrice = Number($('#budget').value),
      maxWalk = Number($('#walk').value),
      cat = $('#category').value,
      newOnly = $('#new-only').checked;
  let mission = data.missions.find(m => Number(m.id) === Number(activeMission) && !m.completed_at);
  return data.restaurants.filter(r =>
    (!maxPrice || Number(r.price) <= maxPrice) &&
    (!maxWalk || Number(r.walking_minutes) <= maxWalk) &&
    (!cat || r.category === cat) &&
    (!newOnly || !data.visited_ids.includes(Number(r.id))) &&
    (hunger === 'medium' || r.fullness === hunger || r.fullness === 'medium') &&
    missionMatches(r, mission)
  );
}

function restaurantRow(r) {
  const done = data.visited_ids.includes(Number(r.id));
  const ratingStr = r.avg_rating ? ` · ⭐ ${r.avg_rating}` : '';
  return `<article class="restaurant" data-open-id="${r.id}">
    <div class="restaurant-left">
      <span class="emoji">${em[r.category] || '🍽️'}</span>
      <div>
        <span class="tag ${done ? 'done' : ''}">${done ? '✓ 已探索' : '✦ 待探索'}</span>
        <h3>${escapeHtml(r.name)}</h3>
        <p>${escapeHtml(r.category)} · 步行約 ${Number(r.walking_minutes)} 分鐘${ratingStr}</p>
      </div>
    </div>
    <div class="meta"><b>${money(Number(r.price))}</b><span>${Number(r.is_demo) ? '示範價' : '參考價'}</span></div>
  </article>`;
}

function renderFilters() {
  let cats = [...new Set(data.restaurants.map(r => r.category))];
  let v = $('#category').value;
  $('#category').innerHTML = '<option value="">所有料理</option>' + cats.map(c => `<option value="${escapeHtml(c)}">${escapeHtml(c)}</option>`).join('');
  $('#category').value = cats.includes(v) ? v : '';
  renderRestaurants();
}

function renderRestaurants() {
  let rows = filtered();
  const m = data.missions.find(x => Number(x.id) === Number(activeMission) && !x.completed_at);
  $('#active-mission-pill').textContent = m ? `任務：${m.title}` : '依需求篩選';
  $('#count').textContent = `${rows.length} 家候選餐廳`;
  $('#pick').disabled = !rows.length;
  $('#restaurant-list').innerHTML = rows.length
    ? rows.map(restaurantRow).join('')
    : '<div class="empty">找不到符合條件的餐廳，請放寬預算、料理、飢餓程度或步行時間；也可以換一項任務。</div>';

  $$('[data-open-id]').forEach(el => {
    el.onclick = () => {
      const r = data.restaurants.find(x => Number(x.id) === Number(el.dataset.openId));
      if (r) openRestaurant(r, false);
    };
  });
}

function renderMissions() {
  const quests = data.missions;
  $('#today').textContent = data.date;
  $('#mission-list').innerHTML = quests.map(m => {
    let done = Boolean(m.completed_at), selected = Number(activeMission) === Number(m.id);
    return `<article class="quest ${done ? 'completed' : ''}">
      <div class="quest-top">
        <h3>${done ? '✅' : '🧭'} ${escapeHtml(m.title)}</h3>
        <span class="reward">+${m.bonus_xp} XP</span>
      </div>
      <p>${escapeHtml(m.description)}</p>
      <button data-choose="${m.id}" ${done ? 'disabled' : ''}>${done ? '已完成' : selected ? '✓ 已選擇，去找美食' : '接受這個任務'}</button>
    </article>`;
  }).join('') || '<div class="empty">今天沒有符合條件的任務。</div>';

  $$('[data-choose]').forEach(btn => btn.onclick = () => {
    activeMission = Number(btn.dataset.choose);
    renderMissions();
    navigate('discover');
    renderRestaurants();
    alertMsg('已選擇探索任務！請先篩選餐廳並抽籤，用餐後再回報完成。');
  });

  // 每週挑戰
  $('#week-label').textContent = `週起 ${data.week_start}`;
  $('#weekly-list').innerHTML = (data.weekly_missions || []).map(w => {
    const done = Boolean(w.completed_at);
    const pct = Math.min(100, Math.round((Number(w.progress_count) / Number(w.target_count)) * 100));
    return `<article class="quest ${done ? 'completed' : ''}">
      <div class="quest-top">
        <h3>${done ? '🏆' : '📅'} ${escapeHtml(w.title)}</h3>
        <span class="reward">+${w.bonus_xp} XP</span>
      </div>
      <p>${escapeHtml(w.description)}（進度：${w.progress_count} / ${w.target_count}）</p>
      <div class="bar light"><i style="width:${pct}%"></i></div>
    </article>`;
  }).join('');
}

function renderCollection() {
  let visited = new Set(data.visited_ids.map(Number));
  $('#collection-count').textContent = `${visited.size} / ${data.restaurants.length}`;
  $('#collection-list').innerHTML = data.restaurants.map(r => {
    let done = visited.has(Number(r.id));
    return `<div class="collection-card ${done ? '' : 'locked'}">
      <span class="symbol">${done ? (em[r.category] || '🍽️') : '🔒'}</span>
      <strong>${done ? escapeHtml(r.name) : '尚未解鎖'}</strong>
      <small>${done ? escapeHtml(r.category) + (r.avg_rating ? ` · ⭐ ${r.avg_rating}` : '') : '完成探索即可解鎖'}</small>
    </div>`;
  }).join('');

  $('#history-list').innerHTML = data.history.length
    ? data.history.map(h => `<div class="history-row">
        <div>
          <b>${escapeHtml(h.name)}</b> ${h.rating ? `⭐${h.rating}` : ''}<br>
          <span>${escapeHtml(h.visit_date)} · ${escapeHtml(h.category)}</span>
          ${h.note ? `<p class="history-note">「${escapeHtml(h.note)}」</p>` : ''}
        </div>
        <strong>+${h.xp_earned} XP</strong>
      </div>`).join('')
    : '<div class="empty">還沒有探索紀錄，開始你的第一餐！</div>';
}

function renderBadges() {
  let xp = Number(data.user.xp), level = Number(data.user.level);
  $('#progress-level').textContent = `LV ${level}`;
  $('#progress-label').textContent = `距離下一級還差 ${250 - (xp % 250)} XP`;
  $('#progress-bar').style.width = `${(xp % 250) / 250 * 100}%`;
  $('#badge-list').innerHTML = data.badges.map(b => `<div class="badge-card ${b.earned ? '' : 'locked'}">
    <span class="symbol">${escapeHtml(b.icon)}</span>
    <h3>${escapeHtml(b.name)}</h3>
    <p>${b.earned ? '✓ 已獲得' : `${b.progress} / ${b.goal}`}</p>
  </div>`).join('');
}

function renderManage() {
  const u = data.user;
  if (u.is_guest) {
    $('#account-status').textContent = '目前為訪客模式。註冊帳號可保留現有 XP 與圖鑑，方便跨裝置使用。';
    $('#auth-forms').classList.remove('hidden');
    $('#auth-logged').classList.add('hidden');
  } else {
    $('#account-status').textContent = `已登入：${u.display_name}（@${u.username}）· 目前 LV ${u.level}`;
    $('#auth-forms').classList.add('hidden');
    $('#auth-logged').classList.remove('hidden');
  }

  if (isAdmin) {
    $('#admin-status').textContent = '已通過管理員驗證，現在可以新增、編輯或移除餐廳資料。';
    $('#admin-login-form').classList.add('hidden');
    $('#admin-logged').classList.remove('hidden');
    $('#admin-manage-area').classList.remove('hidden');
  } else {
    $('#admin-status').textContent = '新增、編輯或移除餐廳需先驗證管理員帳密，避免一般使用者誤改資料。';
    $('#admin-login-form').classList.remove('hidden');
    $('#admin-logged').classList.add('hidden');
    $('#admin-manage-area').classList.add('hidden');
  }

  $('#manage-rest-list').innerHTML = data.restaurants.map(r => `<div class="manage-row">
    <div>
      <strong>${escapeHtml(r.name)}</strong>
      <span>${escapeHtml(r.category)} · NT$ ${r.price} · 步行 ${r.walking_minutes} 分</span>
    </div>
    <div class="btn-row">
      <button type="button" class="secondary" data-edit-rest="${r.id}">編輯</button>
      <button type="button" class="danger" data-del-rest="${r.id}">移除</button>
    </div>
  </div>`).join('');

  $$('[data-edit-rest]').forEach(btn => btn.onclick = () => {
    const r = data.restaurants.find(x => Number(x.id) === Number(btn.dataset.editRest));
    if (!r) return;
    $('#form-rest-title').textContent = `✏️ 編輯餐廳：${r.name}`;
    $('#rest-id').value = r.id;
    $('#rest-name').value = r.name;
    $('#rest-cat').value = r.category;
    $('#rest-price').value = r.price;
    $('#rest-walk').value = r.walking_minutes;
    $('#rest-fullness').value = r.fullness;
    $('#rest-addr').value = r.address || '';
    $('#rest-map').value = r.map_url || '';
    $('#rest-desc').value = r.description || '';
    $('#btn-cancel-rest').classList.remove('hidden');
    $('#form-rest-title').scrollIntoView({behavior: 'smooth'});
  });

  $$('[data-del-rest]').forEach(btn => btn.onclick = async () => {
    if (!confirm('確定要移除這家餐廳嗎？（過去的探索紀錄仍會保留）')) return;
    try {
      const out = await api('delete_restaurant', {id: Number(btn.dataset.delRest)});
      data = out.data;
      renderAll();
      alertMsg(out.message);
    } catch (e) { alertMsg(e.message); }
  });
}

function resetRestForm() {
  $('#form-rest-title').textContent = '🏪 新增校園周邊真實餐廳';
  $('#rest-id').value = '';
  ['#rest-name','#rest-cat','#rest-price','#rest-walk','#rest-addr','#rest-map','#rest-desc'].forEach(s => $(s).value = '');
  $('#rest-fullness').value = 'medium';
  $('#btn-cancel-rest').classList.add('hidden');
}

function renderAll() {
  let u = data.user;
  $('#user-greeting').textContent = u.is_guest ? '校園美食探險（訪客）' : `探險家：${u.display_name}`;
  $('#stat-visits').textContent = u.visits;
  $('#stat-unique').textContent = u.unique;
  $('#stat-xp').textContent = u.xp;
  $('#level').textContent = `LV ${u.level} · ${u.xp} XP`;
  renderFilters();
  renderMissions();
  renderCollection();
  renderBadges();
  renderManage();
}

function setStars(n) {
  selectedStar = n;
  $$('#star-picker button').forEach(b => b.classList.toggle('on', Number(b.dataset.star) <= n));
}

function openRestaurant(r, isPicked = true) {
  currentRestaurant = r;
  $('#modal-eyebrow').textContent = isPicked ? 'YOUR FOOD PICK' : 'RESTAURANT INFO';
  $('#modal-emoji').textContent = em[r.category] || '🍽️';
  $('#modal-title').textContent = r.name;
  $('#modal-info').textContent = `${r.category} · 參考價 ${money(r.price)} · 步行約 ${r.walking_minutes} 分鐘`;
  $('#modal-desc').textContent = [r.address, r.description].filter(Boolean).join('｜');

  const mapQuery = encodeURIComponent(`${r.name} ${r.address || '石牌'}`);
  $('#modal-map-link').href = r.map_url ? r.map_url : `https://www.google.com/maps/search/?api=1&query=${mapQuery}`;

  const m = data.missions.find(x => Number(x.id) === Number(activeMission) && !x.completed_at);
  $('#modal-mission').textContent = m
    ? `目前任務：${m.title}（+${m.bonus_xp} XP）`
    : '一般探索：首次紀錄可獲得 50 XP，再次探索可獲得 30 XP';

  setStars(5);
  $('#visit-note').value = '';
  $('#record-visit').disabled = false;
  $('#modal').classList.remove('hidden');
}

function closeModal() {
  $('#modal').classList.add('hidden');
  currentRestaurant = null;
}

async function record() {
  if (!currentRestaurant) return;
  const btn = $('#record-visit');
  btn.disabled = true;
  try {
    let out = await api('visit', {
      restaurant_id: currentRestaurant.id,
      mission_id: activeMission || null,
      rating: selectedStar,
      note: $('#visit-note').value.trim(),
    });
    data = out.data;
    activeMission = null;
    closeModal();
    renderAll();
    navigate('collection');
    let extra = out.weekly_bonus ? `（含每週挑戰 +${out.weekly_bonus} XP！）` : '';
    alertMsg(`🎉 探索完成！獲得 ${out.earned_xp} XP${out.first_visit ? '，解鎖新店家圖鑑！' : '！'}${extra}`);
  } catch (e) {
    btn.disabled = false;
    alertMsg(e.message);
    closeModal();
  }
}

async function boot() {
  try {
    let r = await api();
    csrf = r.csrf;
    isAdmin = Boolean(r.is_admin);
    data = r.data;
    renderAll();
    if (data.restaurants.some(x => Number(x.is_demo) === 1)) {
      let hint = document.createElement('p');
      hint.className = 'demo-notice';
      hint.textContent = '目前包含示範店家；你可以直接到下方「⚙️ 管理」分頁新增或編輯真實店家。';
      $('#restaurant-list').before(hint);
    }
  } catch (e) {
    alertMsg(e.message);
    $('#restaurant-list').innerHTML = '<div class="empty">請先啟動 XAMPP（Apache + MySQL）並匯入 sql/schema.sql 後重新整理頁面。</div>';
  }
}

// 事件綁定
$$('.nav').forEach(el => el.addEventListener('click', () => navigate(el.dataset.panel)));
$$('[data-hunger]').forEach(btn => btn.addEventListener('click', () => {
  hunger = btn.dataset.hunger;
  $$('[data-hunger]').forEach(b => b.classList.toggle('selected', b === btn));
  renderRestaurants();
}));
['#budget', '#walk', '#category', '#new-only'].forEach(s => $(s).addEventListener('change', renderRestaurants));
$$('#star-picker button').forEach(b => b.addEventListener('click', () => setStars(Number(b.dataset.star))));

// 抽籤動畫
$('#pick').onclick = () => {
  let rows = filtered();
  if (!rows.length) return;
  const btn = $('#pick');
  btn.disabled = true;
  let ticks = 0;
  const timer = setInterval(() => {
    const temp = rows[Math.floor(Math.random() * rows.length)];
    btn.textContent = `🎲 ${temp.name.slice(0, 8)}...`;
    ticks++;
    if (ticks >= 10) {
      clearInterval(timer);
      btn.textContent = '🎲 幫我抽一家';
      btn.disabled = false;
      const chosen = rows[Math.floor(Math.random() * rows.length)];
      openRestaurant(chosen, true);
    }
  }, 70);
};

$('#close-modal').onclick = closeModal;
$('#modal').addEventListener('click', e => { if (e.target === $('#modal')) closeModal(); });
$('#record-visit').onclick = record;
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });

// 帳號按鈕
$('#btn-register').onclick = async () => {
  try {
    const out = await api('register', {
      username: $('#auth-user').value,
      password: $('#auth-pass').value,
      display_name: $('#auth-name').value,
    });
    data = out.data;
    $('#auth-pass').value = '';
    renderAll();
    alertMsg(out.message);
  } catch (e) { alertMsg(e.message); }
};
$('#btn-login').onclick = async () => {
  try {
    const out = await api('login', {
      username: $('#auth-user').value,
      password: $('#auth-pass').value,
    });
    data = out.data;
    $('#auth-pass').value = '';
    renderAll();
    alertMsg(out.message);
  } catch (e) { alertMsg(e.message); }
};
$('#btn-logout').onclick = async () => {
  try {
    const out = await api('logout', {});
    data = out.data;
    renderAll();
    alertMsg(out.message);
  } catch (e) { alertMsg(e.message); }
};

// 管理員驗證按鈕
async function doAdminLogin() {
  try {
    const out = await api('admin_login', {
      username: $('#admin-user').value,
      password: $('#admin-pass').value,
    });
    isAdmin = Boolean(out.is_admin);
    $('#admin-pass').value = '';
    renderManage();
    alertMsg(out.message);
  } catch (e) { alertMsg(e.message); }
}
$('#btn-admin-login').onclick = doAdminLogin;
$('#admin-pass').addEventListener('keydown', e => { if (e.key === 'Enter') doAdminLogin(); });
$('#btn-admin-logout').onclick = async () => {
  try {
    const out = await api('admin_logout', {});
    isAdmin = false;
    resetRestForm();
    renderManage();
    alertMsg(out.message);
  } catch (e) { alertMsg(e.message); }
};

// 店家管理按鈕
$('#btn-save-rest').onclick = async () => {
  try {
    const out = await api('save_restaurant', {
      id: $('#rest-id').value || null,
      name: $('#rest-name').value,
      category: $('#rest-cat').value,
      price: $('#rest-price').value,
      walking_minutes: $('#rest-walk').value,
      fullness: $('#rest-fullness').value,
      address: $('#rest-addr').value,
      map_url: $('#rest-map').value,
      description: $('#rest-desc').value,
    });
    data = out.data;
    resetRestForm();
    renderAll();
    alertMsg(out.message);
  } catch (e) { alertMsg(e.message); }
};
$('#btn-cancel-rest').onclick = resetRestForm;

if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
  navigator.serviceWorker.register('sw.js').catch(() => {});
}
boot();
