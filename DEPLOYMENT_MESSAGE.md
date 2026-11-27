# Deployment Notice

WebLingo is now organized for a split deployment:

- **Source code**: hosted on GitHub.
- **Web app (dashboard + APIs + widget)**: deployed on Vercel.
- **LibreTranslate engine**: runs on your own server / VPS (not on Vercel).
- **Database**: MySQL (local for development, Hostinger/remote MySQL for production).

## Architecture

```text
GitHub repository
   └── Vercel (Next.js app)
         ├── Dashboard & APIs
         ├── Widget (widget.js)
         └── MySQL database connection (DATABASE_URL)
              └── LibreTranslate server (your VPS, e.g. http://your-server:8089)
```

## Deploy steps

1. Push the latest code to GitHub.
2. Import the repository into Vercel and set the environment variables:
   - `DATABASE_URL` (MySQL)
   - `JWT_SECRET`
   - `LIBRETRANSLATE_URL` (your server URL)
   - `NEXT_PUBLIC_APP_URL` (your Vercel URL)
3. Create the MySQL database and run `npm run db:push` (or import `migrations/mysql_schema.sql`).
4. Ensure the LibreTranslate server is running and reachable from Vercel.
5. Verify `https://your-app.vercel.app/api/health` returns `{"ok":true,...}`.

## Notes

- LibreTranslate must stay on a separate server because Vercel functions are not suited for the CPU-heavy translation workload.
- The widget (`widget.js`) is served from the Vercel deployment.
- Use HTTPS for LibreTranslate in production so translated text is encrypted in transit.