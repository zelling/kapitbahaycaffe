(() => {
  'use strict';

  const openDialog = (dialog, trigger) => {
    dialog.__appModalTrigger = trigger;
    dialog.showModal();
  };

  const setUpDialog = (dialog) => {
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) {
        dialog.close();
      }
    });

    dialog.querySelectorAll('[data-modal-close]').forEach((button) => {
      button.addEventListener('click', () => dialog.close());
    });

    dialog.addEventListener('close', () => {
      const href = dialog.dataset.closeHref;
      const trigger = dialog.__appModalTrigger;

      if (href) {
        window.location.replace(href);
        return;
      }

      if (trigger && document.contains(trigger)) {
        trigger.focus();
      }
    });
  };

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('dialog.app-modal').forEach(setUpDialog);

    document.querySelectorAll('button[data-modal-open]').forEach((button) => {
      button.addEventListener('click', () => {
        const dialog = document.getElementById(button.dataset.modalOpen);

        if (dialog) {
          openDialog(dialog, button);
        }
      });
    });

    document.querySelectorAll('dialog[data-open-on-load]').forEach((dialog) => {
      dialog.showModal();
    });

    const confirmDialog = document.createElement('dialog');
    const confirmTitle = document.createElement('h2');
    const confirmMessage = document.createElement('p');
    const confirmActions = document.createElement('div');
    const cancelButton = document.createElement('button');
    const confirmButton = document.createElement('button');
    let pendingForm = null;

    confirmDialog.className = 'app-modal app-modal-confirm';
    confirmDialog.setAttribute('aria-labelledby', 'app-archive-confirm-title');
    confirmTitle.id = 'app-archive-confirm-title';
    confirmTitle.textContent = 'Archive item?';
    confirmActions.className = 'app-modal-actions';
    cancelButton.type = 'button';
    cancelButton.className = 'app-btn-secondary';
    cancelButton.textContent = 'Cancel';
    confirmButton.type = 'button';
    confirmButton.className = 'app-btn-primary';
    confirmButton.textContent = 'Archive';
    confirmActions.append(cancelButton, confirmButton);
    confirmDialog.append(confirmTitle, confirmMessage, confirmActions);
    document.body.append(confirmDialog);
    setUpDialog(confirmDialog);

    cancelButton.addEventListener('click', () => confirmDialog.close());
    confirmButton.addEventListener('click', () => {
      const form = pendingForm;
      confirmDialog.close();

      if (form) {
        form.submit();
      }
    });

    document.querySelectorAll('form[data-archive-confirm]').forEach((form) => {
      form.addEventListener('submit', (event) => {
        event.preventDefault();
        pendingForm = form;
        confirmDialog.__appModalTrigger = event.submitter;
        confirmMessage.textContent = `Archive ${form.dataset.archiveName}?`;
        confirmDialog.showModal();
      });
    });
  });
})();
