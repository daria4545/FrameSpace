const DB_KEYS = {
  USERS: 'framespace_users',
  ORDERS: 'framespace_orders',
  CURRENT: 'framespace_session'
};

const HALLS_INFO = {
  cyclorama: { title: 'Зал «Белый куб»', price: 2700 },
  neon: { title: 'Зал «Киберпанк»', price: 3200 },
  loft: { title: 'Зал «Лофт Арт»', price: 2400 }
};

async function hashPassword(password) {
  const msgUint8 = new TextEncoder().encode(password);
  const hashBuffer = await crypto.subtle.digest('SHA-256', msgUint8);
  return Array.from(new Uint8Array(hashBuffer)).map(b => b.toString(16).padStart(2, '0')).join('');
}

async function initDB() {
  if (!localStorage.getItem(DB_KEYS.USERS)) {
    const adminPass = await hashPassword('admin1234');
    const defaultUsers = [
      {
        login: 'admin',
        pass: adminPass,
        name: 'Администратор FrameSpace',
        phone: '+7 (900) 000-00-00',
        email: 'admin@framespace.ru',
        role: 'admin'
      }
    ];
    localStorage.setItem(DB_KEYS.USERS, JSON.stringify(defaultUsers));
  }
  if (!localStorage.getItem(DB_KEYS.ORDERS)) {
    localStorage.setItem(DB_KEYS.ORDERS, JSON.stringify([]));
  }
}

function getUsers() {
  return JSON.parse(localStorage.getItem(DB_KEYS.USERS) || '[]');
}

function saveUsers(users) {
  localStorage.setItem(DB_KEYS.USERS, JSON.stringify(users));
}

function getOrders() {
  return JSON.parse(localStorage.getItem(DB_KEYS.ORDERS) || '[]');
}

function saveOrders(orders) {
  localStorage.setItem(DB_KEYS.ORDERS, JSON.stringify(orders));
}

initDB();
