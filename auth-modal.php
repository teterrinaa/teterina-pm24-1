  <div class="modal" id="auth-modal" aria-hidden="true">
    <div class="modal__dialog" role="dialog" aria-modal="true" aria-label="Регистрация и вход">
      <button type="button" class="modal__close" data-close-modal aria-label="Закрыть">
        <svg width="20" height="20" aria-hidden="true"><use href="#i-close"/></svg>
      </button>

      <div class="tabs" role="tablist">
        <button type="button" class="tabs__btn" role="tab" data-tab="register">Регистрация</button>
        <button type="button" class="tabs__btn" role="tab" data-tab="login">Авторизация</button>
      </div>

      <form class="form" id="register-form" data-form="register" novalidate hidden>
        <div class="form__grid form__grid--register">
          <div class="field field--name">
            <input class="field__input" type="text" id="reg-name" name="name" placeholder=" " autocomplete="name" data-rule="name" required>
            <label class="field__label" for="reg-name">Ваше имя</label>
            <span class="field__error" aria-live="polite"></span>
          </div>
          <div class="field field--email">
            <input class="field__input" type="email" id="reg-email" name="email" placeholder=" " autocomplete="email" data-rule="email" required>
            <label class="field__label" for="reg-email">Email</label>
            <span class="field__error" aria-live="polite"></span>
          </div>
          <div class="field field--phone">
            <input class="field__input" type="tel" id="reg-phone" name="phone" placeholder=" " autocomplete="tel" data-rule="phone" required>
            <label class="field__label" for="reg-phone">Мобильный телефон</label>
            <span class="field__error" aria-live="polite"></span>
          </div>
          <div class="field field--password">
            <input class="field__input" type="password" id="reg-password" name="password" placeholder=" " autocomplete="new-password" data-rule="password" required>
            <label class="field__label" for="reg-password">Пароль</label>
            <span class="field__error" aria-live="polite"></span>
          </div>
          <div class="field field--confirm">
            <input class="field__input" type="password" id="reg-confirm" name="passwordConfirm" placeholder=" " autocomplete="new-password" data-rule="confirm" required>
            <label class="field__label" for="reg-confirm">Повторите пароль</label>
            <span class="field__error" aria-live="polite"></span>
          </div>
        </div>

        <label class="check">
          <input type="checkbox" name="agree" id="reg-agree">
          <span class="check__box" aria-hidden="true"></span>
          <span>Согласен на обработку <a href="#privacy-info" data-dialog-target="privacy-info">персональных данных</a></span>
        </label>

        <button type="submit" class="btn btn--primary btn--block form__submit" id="reg-submit" disabled>Зарегистрироваться</button>

        <p class="form__note">
          <svg width="20" height="20" aria-hidden="true"><use href="#i-info"/></svg>
          Все поля обязательны для заполнения
        </p>
      </form>

      <form class="form" id="login-form" data-form="login" novalidate hidden>
        <div class="form__grid form__grid--login">
          <div class="field">
            <input class="field__input" type="email" id="login-email" name="email" placeholder=" " autocomplete="email" data-rule="email" required>
            <label class="field__label" for="login-email">Email</label>
            <span class="field__error" aria-live="polite"></span>
          </div>
          <div class="field">
            <input class="field__input" type="password" id="login-password" name="password" placeholder=" " autocomplete="current-password" data-rule="login-password" required>
            <label class="field__label" for="login-password">Пароль</label>
            <span class="field__error" aria-live="polite"></span>
          </div>
        </div>

        <button type="submit" class="btn btn--primary btn--block form__submit">Войти</button>

        <p class="form__note">
          <svg width="20" height="20" aria-hidden="true"><use href="#i-info"/></svg>
          Все поля обязательны для заполнения
        </p>
      </form>
    </div>
  </div>
<dialog class="info-dialog" id="privacy-info" aria-labelledby="privacy-title">
  <button type="button" class="notice__close" data-dialog-close aria-label="Закрыть информацию о данных"><img src="assets/close.svg" width="20" height="20" alt=""></button>
  <h2 id="privacy-title">Обработка персональных данных</h2>
  <p>В этом учебном проекте при регистрации сохраняются имя, email, телефон и хеш пароля. Пароль в открытом виде не сохраняется.</p>
  <p>Email и пароль используются для входа. Имя пользователя отображается в шапке после входа и рядом с опубликованными им материалами.</p>
  <p>Посты и прикреплённые файлы доступны посетителям сайта. Email, телефон и хеш пароля в материалах не показываются.</p>
</dialog>
