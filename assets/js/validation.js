document.querySelectorAll('form[data-account]').forEach(form => {
 form.addEventListener('submit', event => {
  const name = form.elements.full_name;
  const password = form.querySelector('[data-new-password]');
  let error = '';
  if (name && !/^[A-Za-z]+(?: [A-Za-z]+)*$/.test(name.value.trim())) error = 'Name must contain letters and spaces only.';
  else if (password && !/^(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s])[!-~]{6,8}$/.test(password.value)) error = 'Password must be 6–8 characters with uppercase, number, special character and no spaces.';
  else if (password && password.value !== form.elements.confirm_password.value) error = 'Passwords do not match.';
  if (error) { event.preventDefault(); alert(error); }
 });
});
