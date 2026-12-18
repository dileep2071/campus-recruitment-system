#!/usr/bin/env python3
"""Chromium responsive, accessibility and interaction checks for CampusConnect.
Run against a fresh demo installation. No string-based wait_for_function is used
because the application intentionally enforces a CSP without unsafe-eval.
"""
from __future__ import annotations

import os
import sys
from pathlib import Path

from playwright.sync_api import sync_playwright

BASE = os.environ.get("CAMPUS_TEST_BASE", "http://127.0.0.1:8090").rstrip("/") + "/"
SCREENSHOTS = Path(os.environ["SCREENSHOT_DIR"]) if os.environ.get("SCREENSHOT_DIR") else None
if SCREENSHOTS:
    SCREENSHOTS.mkdir(parents=True, exist_ok=True)
PASSES = 0
FAILURES: list[str] = []
CONSOLE_ERRORS: list[str] = []


def check(condition: bool, label: str, detail: str = "") -> None:
    global PASSES
    if condition:
        PASSES += 1
        print("PASS", label)
    else:
        FAILURES.append(label + (": " + detail if detail else ""))
        print("FAIL", label, detail)


def url(route: str) -> str:
    return BASE + "index.php?r=" + route


def watch(page, label: str) -> None:
    page.on("console", lambda message: CONSOLE_ERRORS.append(f"{label} console {message.type}: {message.text}") if message.type == "error" else None)
    page.on("pageerror", lambda error: CONSOLE_ERRORS.append(f"{label} pageerror: {error}"))


def audit(page, label: str) -> None:
    try:
        page.wait_for_load_state("networkidle", timeout=20000)
        result = page.evaluate("""() => {
          const visible = el => { const style = getComputedStyle(el); return style.display !== 'none' && style.visibility !== 'hidden' && el.getClientRects().length > 0; };
          const fields = [...document.querySelectorAll('input:not([type=hidden]), select, textarea')].filter(visible);
          const unnamed = el => !(el.getAttribute('aria-label') || el.getAttribute('aria-labelledby') || el.getAttribute('title') || el.textContent.trim() || (el.querySelector('img[alt]:not([alt=""])')?.alt || ''));
          const ids = [...document.querySelectorAll('[id]')].map(el => el.id);
          const smallButtons = [...document.querySelectorAll('button')].filter(el => visible(el)).filter(el => { const r = el.getBoundingClientRect(); return r.width < 24 || r.height < 24; }).map(el => ({text: el.textContent.trim(), width: el.getBoundingClientRect().width, height: el.getBoundingClientRect().height}));
          return {
            viewport: innerWidth,
            scroll: document.documentElement.scrollWidth,
            duplicates: ids.filter((id, index) => ids.indexOf(id) !== index),
            missingAlt: [...document.images].filter(img => !img.hasAttribute('alt')).map(img => img.src),
            brokenImages: [...document.images].filter(img => visible(img) && (!img.complete || img.naturalWidth === 0)).map(img => img.src),
            unlabeled: fields.filter(el => !el.labels.length && !el.getAttribute('aria-label') && !el.getAttribute('aria-labelledby')).map(el => el.name || el.id || el.tagName),
            unnamedButtons: [...document.querySelectorAll('button')].filter(el => visible(el) && unnamed(el)).map(el => el.outerHTML.slice(0, 180)),
            unnamedLinks: [...document.querySelectorAll('a')].filter(el => visible(el) && unnamed(el)).map(el => el.outerHTML.slice(0, 180)),
            smallButtons,
            h1: document.querySelectorAll('h1').length,
            main: document.querySelectorAll('main').length,
            brokenText: ['Fatal error', 'Undefined array key', 'Undefined variable', 'SQLSTATE', 'Something went wrong', 'Please review the request'].filter(text => document.body.innerText.includes(text))
          };
        }""")
        check(result["scroll"] <= result["viewport"] + 1, label + " has no page overflow", str(result))
        check(not result["duplicates"], label + " has no duplicate IDs", str(result["duplicates"]))
        check(not result["missingAlt"] and not result["brokenImages"], label + " images have alt text and load", str(result["missingAlt"] + result["brokenImages"]))
        check(not result["unlabeled"], label + " fields have labels", str(result["unlabeled"]))
        check(not result["unnamedButtons"], label + " buttons have accessible names", str(result["unnamedButtons"]))
        check(not result["unnamedLinks"], label + " links have accessible names", str(result["unnamedLinks"]))
        check(not result["smallButtons"], label + " button targets are at least 24px", str(result["smallButtons"]))
        check(result["h1"] == 1 and result["main"] == 1, label + " has one H1 and main landmark", str(result))
        check(not result["brokenText"], label + " has no PHP error text", str(result["brokenText"]))
    except Exception as error:
        FAILURES.append(label + " audit exception: " + str(error))
        print("FAIL", label, "audit exception", error)


def open_route(page, route: str, width: int, label: str) -> None:
    page.set_viewport_size({"width": width, "height": 1000 if width > 640 else 844})
    response = page.goto(url(route), wait_until="domcontentloaded", timeout=25000)
    check(response is not None and response.status == 200, f"{label} {route} at {width}px returns 200", str(response.status if response else "no response"))
    audit(page, f"{label} {route} at {width}px")


def login(page, email: str, password: str) -> None:
    page.goto(url("login"), wait_until="domcontentloaded")
    page.locator("#email").fill(email)
    page.locator("#password").fill(password)
    page.locator("button[type=submit]").click()
    page.wait_for_url("**r=dashboard**", timeout=20000)
    page.wait_for_load_state("networkidle")
    check("Welcome back" in page.locator("body").inner_text(), "Browser login reaches " + email)


def capture(page, route: str, width: int, filename: str) -> None:
    if not SCREENSHOTS:
        return
    page.set_viewport_size({"width": width, "height": 1000 if width > 640 else 844})
    page.goto(url(route), wait_until="domcontentloaded")
    page.wait_for_load_state("networkidle")
    page.screenshot(path=str(SCREENSHOTS / filename), full_page=True)


public_routes = ["home", "drives", "public-job&id=1", "about", "contact", "login", "register"]
student_routes = ["dashboard", "jobs", "job&id=1", "job&id=4", "applications", "application&id=1", "application&id=4", "interviews", "offers", "profile", "notifications"]
recruiter_routes = ["dashboard", "jobs", "job&id=1", "recruiter-job-form", "recruiter-job-form&id=1", "applications", "application&id=1", "application&id=3", "interviews", "offers", "profile", "notifications"]
admin_routes = ["dashboard", "jobs", "job&id=3", "applications", "application&id=3", "interviews", "offers", "admin-drives", "admin-drive-form", "admin-users", "admin-messages", "admin-reports", "admin-settings", "admin-activity", "profile", "notifications"]

try:
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(headless=True, args=["--no-sandbox"])
        contexts = {}
        pages = {}
        for role in ["public", "student", "recruiter", "admin"]:
            context = browser.new_context(viewport={"width": 1440, "height": 1000}, reduced_motion="reduce", accept_downloads=True)
            page = context.new_page()
            page.set_default_timeout(20000)
            contexts[role] = context
            pages[role] = page
            watch(page, role)
        public = pages["public"]
        student = pages["student"]
        recruiter = pages["recruiter"]
        admin = pages["admin"]
        login(student, "aarav@student.local", "Student@123")
        login(recruiter, "talent@nexora.local", "Recruit@123")
        login(admin, "admin@campusconnect.local", "Admin@123")

        for route in public_routes:
            for width in (390, 1440):
                open_route(public, route, width, "public")
        for route in student_routes:
            for width in (390, 1440):
                open_route(student, route, width, "student")
        for route in recruiter_routes:
            for width in (390, 1440):
                open_route(recruiter, route, width, "recruiter")
        for route in admin_routes:
            for width in (390, 1440):
                open_route(admin, route, width, "admin")

        for width in (320, 768, 1024):
            for route in ("home", "register"):
                open_route(public, route, width, "public edge")
            for route in ("dashboard", "application&id=4"):
                open_route(student, route, width, "student edge")
            for route in ("dashboard", "application&id=1"):
                open_route(recruiter, route, width, "recruiter edge")
            for route in ("dashboard", "admin-reports"):
                open_route(admin, route, width, "admin edge")

        # Capture clean seed screens before interaction tests mutate records.
        for page, route, width, name in [
            (public, "home", 1440, "campus-home-desktop.png"),
            (public, "home", 390, "campus-home-mobile.png"),
            (student, "dashboard", 1440, "campus-student-desktop.png"),
            (student, "dashboard", 390, "campus-student-mobile.png"),
            (recruiter, "application&id=1", 1440, "campus-recruiter-application.png"),
            (admin, "dashboard", 1440, "campus-admin-desktop.png"),
            (admin, "dashboard", 390, "campus-admin-mobile.png"),
        ]:
            capture(page, route, width, name)
        check(True, "Desktop and mobile screenshots captured" if SCREENSHOTS else "Screenshot directory not requested")
        public.goto(url("home"), wait_until="domcontentloaded")
        check(public.locator(".button-gold").first.evaluate("el => getComputedStyle(el).backgroundImage.includes('gradient') && getComputedStyle(el).color === 'rgb(7, 26, 35)'"), "Public gold CTA retains its contrasting gradient style")
        student.goto(url("dashboard"), wait_until="domcontentloaded")
        check(student.locator(".button-gold").first.evaluate("el => getComputedStyle(el).backgroundImage.includes('gradient') && getComputedStyle(el).color === 'rgb(7, 26, 35)'"), "Dashboard gold CTA retains its contrasting gradient style")

        # Public mobile navigation, outside click, Escape and focus return.
        public.set_viewport_size({"width": 390, "height": 844})
        public.goto(url("home"), wait_until="domcontentloaded")
        menu = public.locator("[data-public-menu]")
        menu.click()
        check(menu.get_attribute("aria-expanded") == "true" and public.locator("[data-public-nav]").is_visible(), "Mobile public menu opens")
        check(public.locator(".public-nav-account a[href*='r=login']").is_visible(), "Mobile menu exposes account actions")
        public.mouse.click(8, 600)
        check(menu.get_attribute("aria-expanded") == "false", "Outside click closes public menu")
        menu.click()
        public.keyboard.press("Escape")
        check(menu.get_attribute("aria-expanded") == "false" and not public.locator("[data-public-nav]").is_visible(), "Escape closes public menu")
        check(public.evaluate("document.activeElement === document.querySelector('[data-public-menu]')"), "Escape returns focus to public menu button")

        # Demo quick-fill, password visibility and role-specific registration fields.
        public.goto(url("login"), wait_until="domcontentloaded")
        public.locator("[data-demo-email]").first.click()
        check(public.locator("#email").input_value() == "aarav@student.local" and public.locator("#password").input_value() == "Student@123", "Demo quick-fill populates student credentials")
        toggle = public.locator("[data-password-toggle]")
        toggle.click()
        check(public.locator("#password").get_attribute("type") == "text", "Password toggle reveals password")
        toggle.click()
        check(public.locator("#password").get_attribute("type") == "password", "Password toggle hides password")
        public.goto(url("register"), wait_until="domcontentloaded")
        public.locator("#role").select_option("recruiter")
        check(not public.locator("[data-role-fields=student]").is_visible() and public.locator("#reg-roll").is_disabled(), "Recruiter registration disables student fields")
        check(public.locator("[data-role-fields=recruiter]").is_visible() and public.locator("#reg-company").is_enabled(), "Recruiter fields become enabled")
        public.locator("#role").select_option("student")
        check(public.locator("[data-role-fields=student]").is_visible() and public.locator("#reg-roll").is_enabled() and public.locator("#reg-company").is_disabled(), "Student registration restores the correct fields")

        # Real contact submission and dismissible status message.
        public.goto(url("contact"), wait_until="domcontentloaded")
        public.locator("#contact-name").fill("Browser Visitor")
        public.locator("#contact-email").fill("browser@example.com")
        public.locator("#contact-subject").fill("Browser interaction enquiry")
        public.locator("#contact-message").fill("This fictional message verifies the browser support workflow.")
        public.locator("button[type=submit]").click()
        public.wait_for_url("**r=contact**")
        public.wait_for_load_state("networkidle")
        check(public.locator("[data-dismiss]").count() == 1, "Contact success flash renders")
        if public.locator("[data-dismiss]").count():
            public.locator("[data-dismiss]").click()
            check(public.locator("[data-dismiss]").count() == 0, "Flash dismiss button removes the alert")

        # Shared off-canvas navigation with Escape, close button and overlay.
        student.set_viewport_size({"width": 390, "height": 844})
        student.goto(url("dashboard"), wait_until="domcontentloaded")
        sidebar_open = student.locator("[data-sidebar-open]")
        sidebar_open.click()
        check(student.locator(".sidebar").is_visible() and student.locator("body").evaluate("el => el.classList.contains('sidebar-open')"), "Mobile student sidebar opens")
        student.keyboard.press("Escape")
        student.locator(".sidebar").wait_for(state="hidden")
        check(not student.locator(".sidebar").is_visible(), "Escape hides student sidebar")
        check(student.evaluate("document.activeElement === document.querySelector('[data-sidebar-open]')"), "Sidebar Escape returns focus to trigger")
        sidebar_open.click()
        student.locator(".sidebar-close").click()
        check(not student.locator("body").evaluate("el => el.classList.contains('sidebar-open')"), "Sidebar close button works")
        sidebar_open.click()
        student.locator(".sidebar-overlay").click(position={"x": 380, "y": 500})
        check(not student.locator("body").evaluate("el => el.classList.contains('sidebar-open')"), "Sidebar overlay click works")

        # Resume filename preview does not require inline JavaScript or a submit.
        student.set_viewport_size({"width": 1440, "height": 1000})
        student.goto(url("profile"), wait_until="domcontentloaded")
        resume_path = str(Path(__file__).resolve().parent.parent / "database" / "seed-resumes" / "seed-aarav.pdf")
        student.locator("#resume-file").set_input_files(resume_path)
        check("seed-aarav.pdf" in student.locator("[data-file-name]").inner_text(), "Resume file selection updates accessible filename text")

        # Confirmation cancellation and acceptance on a real pending offer.
        student.goto(url("application&id=4"), wait_until="domcontentloaded")
        accept = student.locator("form[action*='student-offer-response'] button[value='accepted']").first
        check(accept.count() == 1, "Pending offer acceptance control renders")
        student.once("dialog", lambda dialog: dialog.dismiss())
        accept.click()
        student.wait_for_timeout(300)
        check("r=application" in student.url and "Offer Pending" in student.locator("body").inner_text(), "Dismissing offer confirmation prevents submission")
        student.once("dialog", lambda dialog: dialog.accept())
        accept.click()
        student.wait_for_url("**r=offers**")
        student.wait_for_load_state("networkidle")
        check("Accepted" in student.locator("body").inner_text(), "Accepting confirmation submits the offer response")

        # Interview duration helper and recruiter rejection confirmation cancellation.
        recruiter.goto(url("application&id=1"), wait_until="domcontentloaded")
        recruiter.locator("#interview_end").fill("")
        recruiter.locator("#interview-start").fill("2027-01-15T10:00")
        recruiter.locator("#interview-start").press("Tab")
        check(recruiter.locator("#interview_end").input_value() == "2027-01-15T11:00", "Interview start updates the default end time", recruiter.locator("#interview_end").input_value())
        reject = recruiter.locator("form[action*='recruiter-application-review'] button[value='rejected']")
        recruiter.once("dialog", lambda dialog: dialog.dismiss())
        reject.click()
        recruiter.wait_for_timeout(300)
        check("r=application" in recruiter.url and "Shortlisted" in recruiter.locator("body").inner_text(), "Dismissing recruiter confirmation prevents rejection")

        # Administrator CSV download and mobile table containment.
        admin.goto(url("admin-reports"), wait_until="domcontentloaded")
        with admin.expect_download() as download_info:
            admin.locator("a[href*='admin-reports-export'][href*='applications']").first.click()
        download = download_info.value
        check(download.suggested_filename == "campus-applications-report.csv", "Administrator applications CSV downloads", download.suggested_filename)
        admin.set_viewport_size({"width": 390, "height": 844})
        admin.goto(url("admin-users"), wait_until="domcontentloaded")
        admin.wait_for_load_state("networkidle")
        dimensions = admin.evaluate("""() => { const table = document.querySelector('.table-responsive'); return {page: document.documentElement.scrollWidth, viewport: innerWidth, tableClient: table?.clientWidth || 0, tableScroll: table?.scrollWidth || 0}; }""")
        check(dimensions["page"] <= dimensions["viewport"] + 1 and dimensions["tableScroll"] > dimensions["tableClient"], "Wide mobile table scrolls inside its container", str(dimensions))

        browser.close()

except Exception as error:
    FAILURES.append("Browser suite aborted: " + str(error))
    print("ABORTED", error)

check(not CONSOLE_ERRORS, "No browser console or page errors", " | ".join(CONSOLE_ERRORS[:20]))
TOTAL = PASSES + len(FAILURES)
print(f"\nCHROMIUM RESULT: {TOTAL} checks, {len(FAILURES)} failures ({PASSES} passed)")
for failure in FAILURES:
    print("FAILED:", failure)
sys.exit(1 if FAILURES else 0)
