document.addEventListener('submit', function (event) {
  var form = event.target;
  var button = form.querySelector('.app-switch');
  if (!button) { return; }
  event.preventDefault();
  button.disabled = true;
fetch(window.location.href, {
    method: 'POST',
    body: new FormData(form),
    credentials: 'same-origin',
    headers: { 'X-Requested-With': 'fetch' }
  }).then(function (response) {
    if (!response.ok) { throw new Error('failed'); }
    var turnedOn = button.getAttribute('aria-checked') !== 'true';
    button.setAttribute('aria-checked', turnedOn ? 'true' : 'false');
    form.querySelector('input[name="is_available"]').value = turnedOn ? '0' : '1';
    var label = button.closest('.product-bottom').querySelector('small');
    if (label && label.textContent.trim() !== 'Archived') {
      label.textContent = turnedOn ? 'Available' : 'Unavailable';
    }
    var hidden = button.querySelector('.app-sr-only');
    if (hidden) { hidden.textContent = turnedOn ? 'N/A' : 'Available'; }
  }).catch(function () {
    form.submit();
  }).finally(function () {
    button.disabled = false;
  });
});