'use strict';


const modal = document.getElementById('auth-modal');
if (modal) {
const forms = {
  register: document.getElementById('register-form'),
  login: document.getElementById('login-form'),
};
const tabButtons = modal.querySelectorAll('[data-tab]');
let lastFocused = null;

function switchTab(name) {
  Object.entries(forms).forEach(([key, form]) => { form.hidden = key !== name; });
  tabButtons.forEach((btn) => {
    const active = btn.dataset.tab === name;
    btn.classList.toggle('is-active', active);
    btn.setAttribute('aria-selected', String(active));
  });
}

function openModal(name) {
  lastFocused = document.activeElement;
  switchTab(name);
  modal.classList.add('is-open');
  modal.setAttribute('aria-hidden', 'false');
  document.body.classList.add('no-scroll');
  setTimeout(() => forms[name].querySelector('input').focus(), 260);
}

function closeModal() {
  modal.classList.remove('is-open');
  modal.setAttribute('aria-hidden', 'true');
  document.body.classList.remove('no-scroll');
  if (lastFocused) lastFocused.focus();
}

document.querySelectorAll('[data-open-modal]').forEach((el) =>
  el.addEventListener('click', () => openModal(el.dataset.openModal)));
modal.querySelectorAll('[data-close-modal]').forEach((el) =>
  el.addEventListener('click', closeModal));
tabButtons.forEach((btn) =>
  btn.addEventListener('click', () => switchTab(btn.dataset.tab)));
modal.addEventListener('mousedown', (e) => { if (e.target === modal) closeModal(); });
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
});

const rules = {
  name(value) {
    if (!value.trim()) return 'Введите имя';
    if (!/^[А-Яа-яЁё\s-]+$/.test(value)) return 'Только русские буквы, пробелы и дефисы';
    return '';
  },
  email(value) {
    if (!value.trim()) return 'Введите email';
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value)) return 'Введите корректный email';
    return '';
  },
  phone(value) {
    if (!value.trim()) return 'Введите телефон';
    if (!/^[+\d\s()-]+$/.test(value)) return 'Недопустимые символы в номере';
    const digits = value.replace(/\D/g, '');
    if (!/^[78]9\d{9}$/.test(digits)) return 'Введите мобильный номер, например +7 912 345-67-89';
    return '';
  },
  password(value) {
    if (!value) return 'Введите пароль';
    if (value.length < 6) return 'Минимум 6 символов';
    if (/^\d+$/.test(value)) return 'Пароль не может состоять только из цифр';
    return '';
  },
  confirm(value, form) {
    if (!value) return 'Повторите пароль';
    if (value !== form.elements.password.value) return 'Пароли не совпадают';
    return '';
  },
  'login-password'(value) {
    return value ? '' : 'Введите пароль';
  },
};

function validateField(input) {
  const form = input.form;
  const message = rules[input.dataset.rule](input.value, form);
  input.setCustomValidity(message);
  const field = input.closest('.field');
  field.classList.toggle('is-invalid', !input.validity.valid);
  field.querySelector('.field__error').textContent = input.validationMessage;
  return input.validity.valid;
}

function validateForm(form) {
  let firstInvalid = null;
  form.querySelectorAll('[data-rule]').forEach((input) => {
    if (!validateField(input) && !firstInvalid) firstInvalid = input;
  });
  if (firstInvalid) firstInvalid.focus();
  return !firstInvalid;
}

Object.values(forms).forEach((form) => {
  form.querySelectorAll('[data-rule]').forEach((input) => {
    input.addEventListener('blur', () => { if (input.value) validateField(input); });
    input.addEventListener('input', () => {
      if (input.closest('.field').classList.contains('is-invalid')) validateField(input);
      if (input.dataset.rule === 'password') {
        const confirm = form.elements.passwordConfirm;
        if (confirm && confirm.value) validateField(confirm);
      }
    });
  });
});

const agree = document.getElementById('reg-agree');
const regSubmit = document.getElementById('reg-submit');
agree.addEventListener('change', () => { regSubmit.disabled = !agree.checked; });

// Один пример отправки из лабораторной используем для обеих форм.
function sendAuthForm(form, url) {
  if (form.dataset.sending === 'true') return;
  form.dataset.sending = 'true';
  const submitButton = form.querySelector('[type="submit"]');
  submitButton.disabled = true;
  let formData = new FormData(form);

  return fetch(url, {
    method: 'POST',
    body: formData,
  })
    .then(response => response.json())
    .then((result) => {
      if (result.errors) {
        Object.entries(result.errors).forEach(([name, message]) => {
          const input = form.elements.namedItem(name);
          if (!input) return;

          const field = input.closest('.field');
          if (!field) {
            alert(message);
            return;
          }

          field.classList.add('is-invalid');
          field.querySelector('.field__error').textContent = message;
        });
      } else if (result.success) {
        if (new URLSearchParams(window.location.search).get('next') === 'add-post.php') {
          window.location.assign('add-post.php');
        } else {
          window.location.reload();
        }
      } else if (result.message) {
        alert(result.message);
      }
    })
    .catch((error) => {
      console.log(error);
      alert('Не удалось отправить форму. Попробуйте позже.');
    })
    .finally(() => {
      delete form.dataset.sending;
      submitButton.disabled = form === forms.register && !agree.checked;
    });
}

forms.register.addEventListener('submit', (e) => {
  e.preventDefault();
  if (!agree.checked) return;
  if (!validateForm(forms.register)) return;
  sendAuthForm(forms.register, 'register.php');
});

forms.login.addEventListener('submit', (e) => {
  e.preventDefault();
  if (!validateForm(forms.login)) return;
  sendAuthForm(forms.login, 'login.php');
});

if (new URLSearchParams(window.location.search).get('login') === '1' && document.querySelector('[data-open-modal="login"]')) {
  openModal('login');
}
}

const showMore = document.getElementById('show-more');
if (showMore) {
  const cards = document.getElementById('post-cards');
  const status = document.getElementById('more-message');
  const mobile = window.matchMedia('(max-width: 480px)');
  let serverHasMore = !showMore.hidden;
  let visibleLimit = mobile.matches ? 6 : cards.children.length;
  function updateCards() {
    Array.from(cards.children).forEach((item, index) => { item.hidden = index >= visibleLimit; });
    showMore.hidden = !serverHasMore && visibleLimit >= cards.children.length;
  }
  mobile.addEventListener('change', () => {
    visibleLimit = mobile.matches ? 6 : cards.children.length;
    updateCards();
  });
  updateCards();
  showMore.addEventListener('click', () => {
    if (showMore.disabled) return;
    status.classList.remove('is-error');
    if (visibleLimit < cards.children.length) {
      visibleLimit = Math.min(cards.children.length, visibleLimit + 6);
      updateCards();
      status.textContent = showMore.hidden ? 'Все материалы загружены.' : 'Добавлены следующие материалы.';
      return;
    }
    showMore.disabled = true;
    showMore.setAttribute('aria-busy', 'true');
    showMore.querySelector('span').textContent = 'Загрузка…';
    status.textContent = '';
    const params = new URLSearchParams({more: '1', before: showMore.dataset.before, date: showMore.dataset.date});
    fetch(`index.php?${params}`, {headers: {Accept: 'application/json'}})
      .then(async response => {
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || 'Не удалось загрузить материалы');
        return result;
      })
      .then((result) => {
        cards.insertAdjacentHTML('beforeend', result.html);
        showMore.dataset.before = result.before || '';
        showMore.dataset.date = result.date || '';
        serverHasMore = result.hasMore;
        visibleLimit = mobile.matches ? visibleLimit + 6 : cards.children.length;
        updateCards();
        status.textContent = showMore.hidden ? 'Все материалы загружены.' : 'Добавлены следующие материалы.';
      })
      .catch(() => {
        status.classList.add('is-error');
        status.textContent = 'Не удалось загрузить материалы. Нажмите «Показать еще» повторно.';
      })
      .finally(() => {
        showMore.disabled = false;
        showMore.removeAttribute('aria-busy');
        showMore.querySelector('span').textContent = 'Показать еще';
      });
  });
}

const notice = document.getElementById('post-notice');
if (notice) {
  notice.showModal();
  notice.querySelector('.notice__close').addEventListener('click', () => notice.close());
  notice.addEventListener('click', (event) => {
    if (event.target === notice) {
      const box = notice.getBoundingClientRect();
      if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) {
        notice.close();
      }
    }
  });
}

document.querySelectorAll('[data-dialog-target]').forEach((link) => {
  link.addEventListener('click', (event) => {
    const dialog = document.getElementById(link.dataset.dialogTarget);
    if (!dialog) return;
    event.preventDefault();
    dialog.showModal();
  });
});
document.querySelectorAll('.info-dialog').forEach((dialog) => {
  dialog.querySelector('[data-dialog-close]').addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', (event) => {
    if (event.target === dialog) {
      const bounds = dialog.getBoundingClientRect();
      if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
    }
  });
});

document.querySelectorAll('.post-delete').forEach((form) => {
  form.addEventListener('submit', (event) => {
    if (!confirm('Удалить этот пост и все прикреплённые файлы?')) event.preventDefault();
  });
});

document.querySelectorAll('.admin-delete').forEach((form) => {
  form.addEventListener('submit', (event) => {
    if (!confirm('Удалить эту запись? Связанные вложения материала также могут быть удалены.')) event.preventDefault();
  });
});

const postForm = document.getElementById('post-form');
if (postForm) {
  const title = document.getElementById('post-title');
  const content = document.getElementById('post-content');
  const picker = document.getElementById('post-files');
  const selectedList = document.getElementById('selected-files');
  const publish = document.getElementById('publish-post');
  const pickButton = document.getElementById('pick-files');
  const message = document.getElementById('post-message');
  const uploadBox = document.getElementById('upload-box');
  const allowed = /\.(zip|doc|docx|xls|xlsx|pdf|jpg|png)$/i;
  let selectedFiles = [];
  let sending = false;

  function setPostError(name, text) {
    const error = postForm.querySelector(`[data-post-error="${name}"]`);
    if (error) error.textContent = text;
  }

  function updatePublish() {
    publish.disabled = sending || !title.value.trim() || !content.value.trim() || !selectedFiles.length;
  }

  function renderFiles() {
    selectedList.replaceChildren();
    selectedFiles.forEach((file, index) => {
      const item = document.createElement('li');
      item.className = 'selected-file';
      const name = document.createElement('span');
      name.className = 'selected-file__name';
      name.textContent = file.name;
      name.title = file.name;
      const size = document.createElement('span');
      size.className = 'selected-file__size';
      size.textContent = file.size < 0.05 * 1048576 ? '<0.1 Mb' : `${(file.size / 1048576).toFixed(1)} Mb`;
      const remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'selected-file__remove';
      remove.setAttribute('aria-label', `Убрать файл ${file.name}`);
      const icon = document.createElement('img');
      icon.src = 'assets/close.svg';
      icon.width = 20;
      icon.height = 20;
      icon.alt = '';
      remove.append(icon);
      remove.addEventListener('click', () => {
        if (sending) return;
        selectedFiles.splice(index, 1);
        setPostError('files', '');
        renderFiles();
      });
      item.append(name, size, remove);
      selectedList.append(item);
    });
    updatePublish();
  }

  function addFiles(files) {
    if (sending) return;
    const candidates = [...selectedFiles];
    for (const file of files) {
      if (!allowed.test(file.name) || file.size === 0 || file.size > 10 * 1048576) {
        setPostError('files', 'Выберите допустимый непустой файл размером до 10 МБ');
        return;
      }
      if (!candidates.some(existing => existing.name === file.name && existing.size === file.size && existing.lastModified === file.lastModified)) {
        candidates.push(file);
      }
    }
    if (candidates.length > 10 || candidates.reduce((total, file) => total + file.size, 0) > 30 * 1048576) {
      setPostError('files', 'Допускается до 10 файлов общим размером до 30 МБ');
      return;
    }
    selectedFiles = candidates;
    setPostError('files', '');
    renderFiles();
  }

  pickButton.addEventListener('click', () => picker.click());
  picker.addEventListener('change', () => {
    addFiles(picker.files);
    picker.value = '';
  });
  uploadBox.addEventListener('dragover', (event) => {
    event.preventDefault();
    uploadBox.classList.add('is-dragging');
  });
  uploadBox.addEventListener('dragleave', () => uploadBox.classList.remove('is-dragging'));
  uploadBox.addEventListener('drop', (event) => {
    event.preventDefault();
    uploadBox.classList.remove('is-dragging');
    addFiles(event.dataTransfer.files);
  });
  function resizeEditorInput(input) {
    input.style.height = '0';
    input.style.height = `${input.scrollHeight}px`;
  }

  window.addEventListener('resize', () => [title, content].forEach(resizeEditorInput));
  [title, content].forEach((input) => input.addEventListener('input', () => {
    setPostError(input.name, '');
    resizeEditorInput(input);
    updatePublish();
  }));

  postForm.addEventListener('submit', (event) => {
    event.preventDefault();
    if (sending) return;
    message.textContent = '';
    postForm.querySelectorAll('[data-post-error]').forEach(error => { error.textContent = ''; });
    if (!title.value.trim() || !content.value.trim() || !selectedFiles.length) {
      if (!title.value.trim()) setPostError('title', 'Введите название');
      if (!content.value.trim()) setPostError('content', 'Введите описание');
      if (!selectedFiles.length) setPostError('files', 'Добавьте хотя бы один файл');
      return;
    }

    const data = new FormData(postForm);
    data.delete('files[]');
    selectedFiles.forEach(file => data.append('files[]', file));
    sending = true;
    publish.querySelector('.publish-spinner').hidden = false;
    pickButton.disabled = true;
    title.readOnly = true;
    content.readOnly = true;
    postForm.setAttribute('aria-busy', 'true');
    updatePublish();

    fetch('add-post.php', { method: 'POST', body: data })
      .then(response => response.json())
      .then((result) => {
        if (result.success) {
          window.location.assign(result.url);
        } else if (result.errors) {
          Object.entries(result.errors).forEach(([name, text]) => setPostError(name, text));
        } else {
          message.textContent = result.message || 'Не удалось опубликовать пост';
        }
      })
      .catch(() => { message.textContent = 'Не удалось отправить форму. Попробуйте ещё раз.'; })
      .finally(() => {
        sending = false;
        publish.querySelector('.publish-spinner').hidden = true;
        pickButton.disabled = false;
        title.readOnly = false;
        content.readOnly = false;
        postForm.removeAttribute('aria-busy');
        updatePublish();
      });
  });
}
