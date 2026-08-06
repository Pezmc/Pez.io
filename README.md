# Pez.io

Landing page for [pez.io](https://pez.io) — the shorthand for
[pezcuckow.com](https://www.pezcuckow.com) — plus a tiny short-link redirector.

Plain PHP + Bootstrap on Apache. `.htaccess` forces HTTPS, strips the `www.`, and
sends anything that isn't a real file to `go.php`.

Note: `index.php` includes `lib/util.php` from the pezcuckow.com repo (email
obfuscation), so it expects that checkout as a sibling directory on the server.

## Short links

`pez.io/rope-matcher` → wherever. Links live in [`links.txt`](links.txt); there's
no database. Edit that file and push (then `git pull` on the server), or use the
admin panel at [pez.io/admin](https://pez.io/admin), which edits the same file
and commits and pushes it for you.

Redirects are `302` and uncached, so a typo'd destination never sticks in
anyone's browser.

The admin panel stays disabled until a password hash exists on the server — it's
gitignored, never committed. From the site directory over SSH:

```bash
php -r 'echo password_hash("your-password", PASSWORD_DEFAULT), "\n";' > .admin-password
```

PRs welcome if you spot any mistakes :-)
