-- Дополнительное задание лабораторной №3. Импортировать один раз в базу сайта.
CREATE TABLE roles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(30) NOT NULL,
    name VARCHAR(100) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO roles (id, code, name) VALUES
    (1, 'admin', 'Администратор'),
    (2, 'moderator', 'Модератор'),
    (3, 'user', 'Пользователь');

ALTER TABLE users ADD COLUMN role_id INT UNSIGNED NOT NULL DEFAULT 3;
ALTER TABLE users ADD CONSTRAINT fk_users_roles FOREIGN KEY (role_id) REFERENCES roles (id);
