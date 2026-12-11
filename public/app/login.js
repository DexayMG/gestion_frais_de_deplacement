const form = document.getElementById('loginForm');
const pw = document.getElementById('password');
const email = document.getElementById('email');
const btn = document.getElementById('submitBtn');

document.getElementById('togglePw').addEventListener('click', () => {
  const show = pw.type === 'password';
  pw.type = show ? 'text' : 'password';
});

form.addEventListener('submit', (e) => {
  let ok = true;
  [email, pw].forEach((el) => el.classList.remove('field-error'));
  if (!email.value.trim() || !email.checkValidity()) {
    email.classList.add('field-error');
    ok = false;
  }
  if (!pw.value) {
    pw.classList.add('field-error');
    ok = false;
  }
  if (!ok) {
    e.preventDefault();
    (document.querySelector('.field-error') || email).focus();
    return;
  }
  btn.disabled = true;
  btn.textContent = 'Connexion…';
});
