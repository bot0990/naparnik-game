# Как выложить проект на GitHub (если «Repository not found»)

## Причина ошибки

Одно из двух:

1. **Репозиторий не создан** на https://github.com/bot0990  
2. **Windows сохранил чужой логин** GitHub — тогда GitHub пишет «not found», хотя репозиторий есть.

---

## Шаг 1. Проверьте, что репозиторий есть

Откройте в браузере (под аккаунтом **bot0990**):

**https://github.com/bot0990/naparnik-game**

- Если **404** — создайте репозиторий: https://github.com/new  
  - Name: `naparnik-game`  
  - Public  
  - **Без** README / .gitignore / license  
  - Create repository  

- Если страница **открывается** — переходите к шагу 2.

---

## Шаг 2. Токен доступа (обязательно для HTTPS)

1. https://github.com/settings/tokens  
2. **Generate new token (classic)**  
3. Note: `naparnik-push`  
4. Срок: 90 days (или No expiration)  
5. Поставьте галочку **`repo`** (полный доступ к репозиториям)  
6. Generate token → **скопируйте** (показывается один раз)

---

## Шаг 3. Push с токеном (PowerShell)

В папке проекта:

```powershell
cd "c:\MAMP\htdocs\Диплом"
git remote set-url origin https://github.com/bot0990/naparnik-game.git
git push -u origin main
```

Когда спросит:

| Поле | Значение |
|------|----------|
| Username | `bot0990` |
| Password | **вставьте токен** (не пароль от GitHub!) |

---

## Если снова «not found»

Удалите старый пароль Windows:

1. Пуск → **Диспетчер учётных данных** (Credential Manager)  
2. **Учётные данные Windows**  
3. Найдите `git:https://github.com` → **Удалить**  
4. Повторите `git push` и снова введите `bot0990` + **токен**

Или одной командой (PowerShell от администратора не нужен):

```powershell
cmdkey /delete:LegacyGeneric:target=git:https://github.com
```

---

## Альтернатива: SSH

Если настроен SSH-ключ на GitHub:

```powershell
git remote set-url origin git@github.com:bot0990/naparnik-game.git
git push -u origin main
```

---

После успеха: https://github.com/bot0990/naparnik-game
