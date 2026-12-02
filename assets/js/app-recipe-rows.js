(function () {
  'use strict';

  var maxRows = 15;

  function updateRemoveButtons(rows, addButton) {
    var recipeRows = rows.querySelectorAll('.app-recipe-row');
    recipeRows.forEach(function (row) {
      var removeButton = row.querySelector('[data-recipe-row-remove]');
      if (removeButton) {
        removeButton.hidden = recipeRows.length === 1;
      }
    });
    addButton.disabled = recipeRows.length >= maxRows;
  }

  document.addEventListener('DOMContentLoaded', function () {
    var modal = document.querySelector('#recipe-form-modal');
    var form = modal ? modal.querySelector('form') : null;
    if (!form || form.querySelector('[name="action"]').value !== 'add') {
      return;
    }

    if (modal.querySelector('.app-recipe-modal-error')) {
      modal.scrollTop = 0;
    }

    var rows = form.querySelector('[data-recipe-rows]');
    var addButton = form.querySelector('[data-recipe-row-add]');
    if (!rows || !addButton) {
      return;
    }

    document.querySelectorAll('[data-recipe-menu]').forEach(function (button) {
      button.addEventListener('click', function () {
        form.querySelector('[name="menu_item_id"]').value = button.dataset.recipeMenu;
      });
    });

    addButton.addEventListener('click', function () {
      var recipeRows = rows.querySelectorAll('.app-recipe-row');
      if (recipeRows.length >= maxRows) {
        return;
      }

      var newRow = recipeRows[0].cloneNode(true);
      newRow.querySelector('select').value = '';
      newRow.querySelector('input').value = '';
      rows.appendChild(newRow);
      updateRemoveButtons(rows, addButton);
    });

    rows.addEventListener('click', function (event) {
      var removeButton = event.target.closest('[data-recipe-row-remove]');
      if (!removeButton || rows.querySelectorAll('.app-recipe-row').length === 1) {
        return;
      }
      removeButton.closest('.app-recipe-row').remove();
      updateRemoveButtons(rows, addButton);
    });

    updateRemoveButtons(rows, addButton);
  });
}());
