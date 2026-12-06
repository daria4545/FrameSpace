function getCurrentUser() {
  try {
    return JSON.parse(localStorage.getItem(DB_KEYS.CURRENT));
  } catch (e) {
    return null;
  }
}

function setCurrentUser(user) {
  localStorage.setItem(DB_KEYS.CURRENT, JSON.stringify(user));
}

function logout() {
  localStorage.removeItem(DB_KEYS.CURRENT);
  window.location.href = 'login.html';
}

async function loginUser(login, password) {
  await initDB();
  const users = JSON.parse(localStorage.getItem(DB_KEYS.USERS) || '[]');
  const passHash = await hashPassword(password);
  const user = users.find(u => u.login === login.trim() && u.pass === passHash);
  if (!user) {
    return { ok: false, message: 'Неверный логин или пароль' };
  }
  setCurrentUser({
    login: user.login,
    name: user.name,
    phone: user.phone,
    email: user.email,
    role: user.role || 'user'
  });
  return { ok: true, user };
}

async function registerUser({ login, password, name, phone, email }) {
  await initDB();
  const cleanLogin = login.trim();
  if (!/^[a-zA-Z0-9]{6,}$/.test(cleanLogin)) {
    return { ok: false, message: 'Логин должен содержать минимум 6 символов (латиница и цифры)' };
  }
  if (password.length < 8) {
    return { ok: false, message: 'Пароль должен содержать минимум 8 символов' };
  }
  const users = JSON.parse(localStorage.getItem(DB_KEYS.USERS) || '[]');
  if (users.some(u => u.login.toLowerCase() === cleanLogin.toLowerCase())) {
    return { ok: false, message: 'Этот логин уже занят' };
  }
  const passHash = await hashPassword(password);
  const newUser = {
    login: cleanLogin,
    pass: passHash,
    name: name.trim(),
    phone: phone.trim(),
    email: email.trim(),
    role: 'user'
  };
  users.push(newUser);
  localStorage.setItem(DB_KEYS.USERS, JSON.stringify(users));
  setCurrentUser({
    login: newUser.login,
    name: newUser.name,
    phone: newUser.phone,
    email: newUser.email,
    role: 'user'
  });
  return { ok: true, user: newUser };
}

function requireAuth(role = null) {
  const user = getCurrentUser();
  if (!user) {
    window.location.href = 'login.html';
    return null;
  }
  if (role && user.role !== role) {
    window.location.href = user.role === 'admin' ? 'admin.html' : 'cabinet.html';
    return null;
  }
  return user;
}
