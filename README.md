# Pez.io

Development of personal website, PR's are welcome if you spot any mistakes :-)

## Short links

`pez.io/rope-matcher` → wherever. Links live in [`links.txt`](links.txt); there's no
database.

Add one either by editing `links.txt` and pushing (then `git pull` on the server),
or via the admin panel at [pez.io/admin](https://pez.io/admin), which edits the same
file and commits and pushes it for you.

Redirects are `302` and sent uncached, so a typo'd destination is never stuck in
anyone's browser.

### Enabling the admin panel

The panel is disabled until a password hash exists on the server. It is never
committed (see `.gitignore`). From the site directory over SSH:

```bash
php -r 'echo password_hash("your-password", PASSWORD_DEFAULT), "\n";' > .admin-password
```
