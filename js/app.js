const API_URL = 'api.php';

function escapeHtml(str) {
  if (str === null || str === undefined) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

async function apiGet(action, params = {}) {
  const url = new URL(API_URL, window.location.href);
  url.searchParams.set('action', action);
  Object.entries(params).forEach(([k, v]) => {
    if (v !== null && v !== undefined) url.searchParams.set(k, v);
  });
  const res = await fetch(url.toString(), { credentials: 'same-origin' });
  return await res.json();
}

async function apiPost(action, body = {}) {
  const res = await fetch(`${API_URL}?action=${encodeURIComponent(action)}`, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body)
  });
  return await res.json();
}

async function renderHeader(activePage = '') {
  const navEl = document.getElementById('mainNav');
  if (!navEl) return;

  const sessionRes = await apiGet('session');
  const user = sessionRes.user;

  let html = `<a href="index.html" class="${activePage === 'index' ? 'text-warning' : ''}">Залы и отзывы</a>`;
  html += `<a href="booking.html" class="${activePage === 'booking' ? 'text-warning' : ''}">Забронировать</a>`;

  if (!user) {
    html += `<a href="login.html" class="${activePage === 'login' ? 'text-warning' : ''}">Вход</a>`;
    html += `<a href="register.html" class="btn-accent py-1 px-3">Регистрация</a>`;
    navEl.innerHTML = html;
    return null;
  }

  if (user.role === 'admin') {
    html += `<a href="admin.html" class="${activePage === 'admin' ? 'text-warning' : ''}">Админ-панель</a>`;
  } else {
    html += `<a href="cabinet.html" class="${activePage === 'cabinet' ? 'text-warning' : ''}">Личный кабинет (${escapeHtml(user.login)})</a>`;
  }

  // Центр уведомлений с колокольчиком
  html += `
    <div class="notif-wrapper">
      <button type="button" class="notif-bell" id="notifBellBtn" title="Уведомления">
        🔔 <span class="notif-badge d-none" id="notifBadge">0</span>
      </button>
      <div class="notif-dropdown" id="notifDropdown">
        <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom border-secondary">
          <strong class="small">Уведомления</strong>
          <button type="button" class="btn btn-link btn-sm text-warning p-0 text-decoration-none" id="markReadBtn">Прочитать все</button>
        </div>
        <div id="notifList"><p class="text-muted small mb-0">Загрузка...</p></div>
      </div>
    </div>
    <button type="button" class="nav-link-btn text-danger" id="logoutBtn">Выйти</button>
  `;

  navEl.innerHTML = html;

  document.getElementById('logoutBtn')?.addEventListener('click', async () => {
    await apiPost('logout');
    window.location.href = 'login.html';
  });

  const bellBtn = document.getElementById('notifBellBtn');
  const dropdown = document.getElementById('notifDropdown');
  bellBtn?.addEventListener('click', (e) => {
    e.stopPropagation();
    dropdown.classList.toggle('open');
  });
  document.addEventListener('click', () => dropdown?.classList.remove('open'));
  dropdown?.addEventListener('click', (e) => e.stopPropagation());

  document.getElementById('markReadBtn')?.addEventListener('click', async () => {
    await apiPost('read_notifications');
    loadNotifications();
  });

  await loadNotifications();
  return user;
}

async function loadNotifications() {
  const badge = document.getElementById('notifBadge');
  const list = document.getElementById('notifList');
  if (!badge || !list) return;

  const data = await apiGet('notifications');
  if (!data.ok) return;

  if (data.unread_count > 0) {
    badge.textContent = data.unread_count;
    badge.classList.remove('d-none');
  } else {
    badge.classList.add('d-none');
  }

  if (!data.notifications.length) {
    list.innerHTML = '<p class="text-muted small mb-0">Новых уведомлений пока нет</p>';
    return;
  }

  list.innerHTML = data.notifications.map(n => `
    <div class="notif-item ${Number(n.is_read) === 0 ? 'unread' : ''}">
      <div class="fw-semibold text-warning">${escapeHtml(n.title)}</div>
      <div class="text-light small">${escapeHtml(n.message)}</div>
      <div class="text-muted" style="font-size:0.74rem">${escapeHtml(n.created_at)}</div>
    </div>
  `).join('');
}

function formatMoney(val) {
  return Number(val || 0).toLocaleString('ru-RU') + ' ₽';
}
