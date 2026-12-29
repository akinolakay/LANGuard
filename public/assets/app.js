(() => {
  'use strict';

  const loginForm = document.querySelector('#login-form');
  const passwordForm = document.querySelector('#password-form');
  const workspace = document.querySelector('#workspace');
  const message = document.querySelector('#auth-message');
  const csrfHeader = 'X-CSRF-Token';
  let csrfToken = '';

  function showMessage(text, isError = true) {
    message.textContent = text;
    message.classList.toggle('error', isError);
    message.classList.toggle('success', !isError);
  }

  function setBusy(form, busy) {
    const button = form.querySelector('button[type="submit"]');
    if (button) button.disabled = busy;
  }

  async function request(path, options = {}) {
    const response = await fetch(path, {
      credentials: 'same-origin',
      cache: 'no-store',
      ...options,
    });
    let body = {};
    try { body = await response.json(); } catch {}
    return { response, body };
  }

  async function loadCsrf() {
    const { response, body } = await request('/api/v1/auth/csrf');
    if (!response.ok || typeof body.csrf_token !== 'string') throw new Error('The sign-in service is unavailable. Refresh to try again.');
    csrfToken = body.csrf_token;
  }

  function showLogin() {
    loginForm.hidden = false;
    passwordForm.hidden = true;
    workspace.hidden = true;
  }

  function showPasswordChange() {
    loginForm.hidden = true;
    passwordForm.hidden = false;
    workspace.hidden = true;
    document.querySelector('#current-password').focus();
  }

  function showWorkspace(user, roles) {
    loginForm.hidden = true;
    passwordForm.hidden = true;
    workspace.hidden = false;
    document.querySelector('#welcome-title').textContent = `Welcome, ${user.display_name}`;
    document.querySelector('#identity').textContent = user.username;
    const list = document.querySelector('#role-list');
    list.replaceChildren();
    for (const role of roles) {
      const item = document.createElement('li');
      item.textContent = role.replaceAll('_', ' ');
      list.append(item);
    }
  }

  async function refreshSession() {
    const { response, body } = await request('/api/v1/auth/session');
    if (response.status === 401) {
      showLogin();
      return;
    }
    if (!response.ok) throw new Error('Could not load the session. Refresh to try again.');
    csrfToken = body.csrf_token;
    if (body.password_change_required) {
      showPasswordChange();
      showMessage('Change the initial password to continue.', false);
    } else {
      showWorkspace(body.user, body.roles);
      showMessage('', false);
    }
  }

  loginForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    setBusy(loginForm, true);
    showMessage('');
    const form = new FormData(loginForm);
    try {
      const { response, body } = await request('/api/v1/auth/login', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', [csrfHeader]: csrfToken },
        body: JSON.stringify({ username: form.get('username'), password: form.get('password') }),
      });
      loginForm.elements.password.value = '';
      if (!response.ok) {
        const text = response.status === 429 ? 'Too many attempts. Wait before trying again.'
          : response.status === 401 ? 'Username or password is incorrect.'
            : 'Sign-in failed. Try again.';
        showMessage(text);
        return;
      }
      csrfToken = body.csrf_token;
      if (body.password_change_required) showPasswordChange();
      else await refreshSession();
    } catch {
      showMessage('The sign-in service is unavailable. Try again.');
    } finally {
      setBusy(loginForm, false);
    }
  });

  passwordForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    setBusy(passwordForm, true);
    showMessage('');
    const form = new FormData(passwordForm);
    try {
      const { response, body } = await request('/api/v1/auth/password', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', [csrfHeader]: csrfToken },
        body: JSON.stringify({ current_password: form.get('current_password'), new_password: form.get('new_password') }),
      });
      passwordForm.elements.current_password.value = '';
      passwordForm.elements.new_password.value = '';
      if (!response.ok) {
        showMessage(body.error === 'current_password_incorrect' ? 'Current password is incorrect.'
          : body.error === 'new_password_must_differ' ? 'Choose a different new password.'
            : 'Password change failed. Try again.');
        return;
      }
      csrfToken = body.csrf_token;
      showMessage('Password changed.', false);
      await refreshSession();
    } catch {
      showMessage('The password service is unavailable. Try again.');
    } finally {
      setBusy(passwordForm, false);
    }
  });

  document.querySelector('#logout-button').addEventListener('click', async () => {
    try {
      const { response } = await request('/api/v1/auth/logout', {
        method: 'POST',
        headers: { [csrfHeader]: csrfToken },
      });
      if (!response.ok) throw new Error('Sign-out failed.');
      await loadCsrf();
      showLogin();
      showMessage('You have signed out.', false);
    } catch {
      showMessage('Sign-out failed. Refresh and try again.');
    }
  });

  (async () => {
    try {
      await loadCsrf();
      await refreshSession();
    } catch (error) {
      showLogin();
      showMessage(error instanceof Error ? error.message : 'The sign-in service is unavailable.');
    }
  })();
})();
