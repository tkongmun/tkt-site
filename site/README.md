# TKT tutoring site

A single static page (`index.html`): home, booking and resources views. No build step.

## Put it on GitHub
1. Create a free account at github.com, then click New repository and name it `tkt-site`.
2. Choose "uploading an existing file", drag in `index.html` and `README.md`, then Commit changes.

## Publish it on Hostinger
1. In Hostinger's hPanel, connect your GitHub account (Git section of your hosting plan).
2. Deploy the `tkt-site` repository as a static site to tkongmuntutor.com.

## What works here
- Home page and weekly timetable.
- Booking: students pick hours and the button opens an email to you with those times filled in.
- Resources shows "coming soon". Student login, live bookings and course-specific resources need a backend (for example PocketBase on Hostinger) and are not part of this file.
