const HALL_INFO = {
  cyclorama: { title: 'Зал «Белый куб» (Циклорама)', price: 2700 },
  neon: { title: 'Зал «Киберпанк» (Неон & RGB)', price: 3200 },
  loft: { title: 'Зал «Лофт Арт» (Интерьерный)', price: 2400 }
};

function getOrders() {
  try {
    return JSON.parse(localStorage.getItem(DB_KEYS.ORDERS) || '[]');
  } catch (e) {
    return [];
  }
}

function saveOrders(orders) {
  localStorage.setItem(DB_KEYS.ORDERS, JSON.stringify(orders));
}

function formatDateTime(dtString) {
  if (!dtString) return '—';
  const d = new Date(dtString);
  if (isNaN(d.getTime())) return dtString;
  return d.toLocaleString('ru-RU', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit'
  });
}

function renderNavigation() {
  const nav = document.getElementById('main-nav');
  if (!nav) return;
  const user = typeof getCurrentUser === 'function' ? getCurrentUser() : null;
  if (!user) {
    nav.innerHTML = `
      <a href="index.html#halls">Локации</a>
      <a href="index.html#advantages">О студии</a>
      <a href="login.html">Войти</a>
    `;
  } else if (user.role === 'admin') {
    nav.innerHTML = `
      <a href="admin.html">Дашборд</a>
      <a href="index.html">На сайт</a>
      <a href="#" onclick="logout(); return false;">Выйти (${user.login})</a>
    `;
  } else {
    nav.innerHTML = `
      <a href="booking.html">+ Новая бронь</a>
      <a href="cabinet.html">Личный кабинет</a>
      <a href="#" onclick="logout(); return false;">Выйти</a>
    `;
  }
}

document.addEventListener('DOMContentLoaded', () => {
  renderNavigation();
});
