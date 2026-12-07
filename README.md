# Maidora

**The website, CMS and booking system for Maidora, a home cleaning company in Adelaide, Australia.**
Customers book and price a clean online. The office manages bookings, crews and content from one admin. Cleaners see their jobs from their phone.

🔗 Live: [maidora.au](https://maidora.au)

---

## What it does

**For customers**
- **Booking wizard:** pick the service, the extras and the time, and see the price update as you go, including hourly pricing. There's a sticky price bar on mobile, a trust panel and a help line.
- **Regular cleans:** recurring bookings that can be paused and restarted.
- **Manage a booking** from the signed link in their emails, without creating an account.
- Quote requests, a contact form, job applications, a blog, FAQs, service pages and service areas.

**For the office (admin)**
- **Bookings and calendar,** recurring series, customers and their addresses.
- **Crews and solo cleaners:** week-long invite links, time off and hours worked.
- **Inboxes** for quotes, messages and job applications.
- **CMS:** a page editor with revisions, and the owner can hide pages or home sections. There's also a blog, FAQs, services, prices and extras, reviews, client logos and a media library.
- **Business settings** and SEO redirects.

**For cleaners (crew portal)**
- A month calendar and a page for each job, with the service checklist, notes for the cleaner, and what to collect at the home.
- Cleaners can leave a note, and the office gets an email about it.

## Stack

- **Backend:** Laravel 12, PHP 8.2+, spatie/laravel-medialibrary
- **Frontend:** Inertia.js, React, TypeScript, Tailwind CSS, shadcn/ui (Radix), TipTap, dnd-kit, Motion
- **Email:** Resend
- **Quality:** 400+ tests, with lint and tests running on GitHub Actions on every push to `main` and `develop`

## How it was built

Built in phases with Claude Code, from a written plan for each phase: foundations, then CMS core, then the photography-led redesign, then new pages, then the blog, then inboxes, then bookings, then hourly pricing. The plans are in [`docs/plans`](docs/plans) (in Spanish). After the first release, changes came from training sessions and feedback from the client.

## Running it locally

Requirements: PHP 8.2+, Composer and Node.js.

```bash
git clone https://github.com/Rebe04/maidora.git
cd maidora
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
composer run dev
```

Run the tests:

```bash
php artisan test
```

---

Built by [Raúl Esteban Benítez](https://www.linkedin.com/in/estebanbenitez) · Full stack developer from Colombia.
