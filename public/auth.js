const message = document.querySelector('#message');

function showMessage(text, type = '') {
  message.textContent = text;
  message.className = `message ${type}`;
}

async function sendAuthRequest(url, form) {
  const data = Object.fromEntries(new FormData(form));
  const response = await fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    credentials: 'same-origin',
    body: JSON.stringify(data)
  });
  const result = response.status === 204 ? {} : await response.json();
  if (!response.ok) throw new Error(result.error || 'Request failed.');
  return result;
}

document.querySelector('#login-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  try {
    const result = await sendAuthRequest('/api/auth/login', event.currentTarget);
    showMessage(`Logged in as ${result.user.email}.`, 'success');
  } catch (error) {
    showMessage(error.message, 'error');
  }
});

document.querySelector('#register-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  try {
    const result = await sendAuthRequest('/api/auth/register', event.currentTarget);
    showMessage(`Account created for ${result.user.email}.`, 'success');
  } catch (error) {
    showMessage(error.message, 'error');
  }
});

document.querySelector('#logout-button').addEventListener('click', async () => {
  const response = await fetch('/api/auth/logout', {
    method: 'POST',
    credentials: 'same-origin'
  });
  showMessage(response.ok ? 'You are logged out.' : 'Unable to log out.', response.ok ? 'success' : 'error');
});
