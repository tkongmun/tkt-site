const API_BASE = '/api/collections/users';
const REQUESTS_API = '/api/collections/student_requests';
const TOKEN_KEY = 'tkt_auth_token';
const USER_KEY = 'tkt_user_record';
const message = document.querySelector('#message');

function showMessage(text, type = '') {
  if (!message) return;
  message.textContent = text;
  message.className = `message ${type}`;
}

function authHeaders() {
  const token = localStorage.getItem(TOKEN_KEY);
  return token ? { 'Content-Type': 'application/json', Authorization: `Bearer ${token}` } : { 'Content-Type': 'application/json' };
}

function showGroupRequest() {
  const section = document.querySelector('#group-request');
  if (section) section.hidden = false;
}

async function readResponse(response) {
  const result = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(result.message || result.error || 'Request failed.');
  return result;
}

async function login(email, password) {
  const response = await fetch(`${API_BASE}/auth-with-password`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ identity: email, password })
  });
  const result = await readResponse(response);
  localStorage.setItem(TOKEN_KEY, result.token);
  localStorage.setItem(USER_KEY, JSON.stringify(result.record));
  return result.record;
}

document.querySelector('#login-form')?.addEventListener('submit', async (event) => {
  event.preventDefault();
  const data = Object.fromEntries(new FormData(event.currentTarget));
  try {
    const user = await login(data.email, data.password);
    const next = new URLSearchParams(location.search).get('next');
    if (next) { location.href = next; return; }
    showGroupRequest();
    showMessage(`Logged in as ${user.email}.`, 'success');
  } catch (error) { showMessage(error.message, 'error'); }
});

document.querySelector('#register-form')?.addEventListener('submit', async (event) => {
  event.preventDefault();
  const data = Object.fromEntries(new FormData(event.currentTarget));
  try {
    const response = await fetch(`${API_BASE}/records`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email: data.email, password: data.password, passwordConfirm: data.password })
    });
    await readResponse(response);
    const user = await login(data.email, data.password);
    showGroupRequest();
    showMessage(`Account created for ${user.email}.`, 'success');
  } catch (error) { showMessage(error.message, 'error'); }
});

document.querySelector('#group-request-form')?.addEventListener('submit', async (event) => {
  event.preventDefault();
  const requestedGroups = [...document.querySelectorAll('input[name="groups"]:checked')].map((input) => input.value);
  const user = JSON.parse(localStorage.getItem(USER_KEY) || 'null');
  if (!user?.id || !localStorage.getItem(TOKEN_KEY)) {
    showMessage('Please log in before requesting class access.', 'error');
    return;
  }
  if (!requestedGroups.length) {
    showMessage('Select at least one class or subject.', 'error');
    return;
  }
  try {
    const response = await fetch(`${REQUESTS_API}/records`, {
      method: 'POST',
      headers: authHeaders(),
      body: JSON.stringify({ student: user.id, requestedGroups, status: 'pending' })
    });
    await readResponse(response);
    window.alert('Your access request was submitted for approval.');
    showMessage('Your access request was submitted for approval.', 'success');
  } catch (error) { showMessage(error.message, 'error'); }
});

if (localStorage.getItem(TOKEN_KEY)) showGroupRequest();

document.querySelector('#logout-button')?.addEventListener('click', () => {
  localStorage.removeItem(TOKEN_KEY);
  localStorage.removeItem(USER_KEY);
  showMessage('You are logged out.', 'success');
});