#!/usr/bin/env python3
"""CampusConnect end-to-end HTTP workflow and security checks.
Run against a freshly installed demo database. Requires Python requests.
"""
from __future__ import annotations

import csv
import io
import os
import re
import sys
import time
from datetime import datetime, timedelta
from urllib.parse import parse_qs, urlparse

import requests

BASE = os.environ.get("CAMPUS_TEST_BASE", "http://127.0.0.1:8090").rstrip("/")
INDEX = BASE + "/index.php"
SUFFIX = str(int(time.time()))
CHECKS = 0
FAILURES: list[str] = []


def check(name: str, condition: bool, detail: str = "") -> None:
    global CHECKS
    CHECKS += 1
    if condition:
        print(f"PASS {name}")
    else:
        FAILURES.append(name + (": " + detail if detail else ""))
        print(f"FAIL {name} {detail}")


def require(name: str, condition: bool, detail: str = "") -> None:
    check(name, condition, detail)
    if not condition:
        raise RuntimeError(name + (": " + detail if detail else ""))


def query_id(response: requests.Response, key: str = "id") -> int:
    values = parse_qs(urlparse(response.url).query).get(key, [])
    if not values or not values[0].isdigit():
        raise RuntimeError(f"No numeric {key} in URL {response.url}")
    return int(values[0])


def hidden_all(text: str, name: str) -> list[str]:
    return re.findall(r'name="' + re.escape(name) + r'" value="([^"]*)"', text)


def hidden(text: str, name: str) -> str:
    values = hidden_all(text, name)
    if not values:
        raise RuntimeError(f"Missing hidden field {name}")
    return values[0]


class Client:
    def __init__(self) -> None:
        self.http = requests.Session()
        self.token_value: str | None = None

    def get(self, route: str, expected: int | None = None, **params: str | int) -> requests.Response:
        response = self.http.get(INDEX, params={"r": route, **params}, timeout=20)
        if expected is not None:
            check(f"GET {route} status {expected}", response.status_code == expected, f"got {response.status_code} {response.url}")
        return response

    def csrf(self, route: str = "login", **params: str | int) -> str:
        response = self.get(route, **params)
        match = re.search(r'name="csrf_token" value="([^"]+)"', response.text)
        if not match:
            raise RuntimeError(f"No CSRF token at {route}: {response.status_code} {response.url}")
        self.token_value = match.group(1)
        return self.token_value

    def post(self, route: str, data: dict, token_route: str | None = None, files: dict | None = None, expected: int | None = None) -> requests.Response:
        token = self.csrf(token_route) if token_route or not self.token_value else self.token_value
        payload = {"csrf_token": token, **data}
        response = self.http.post(INDEX, params={"r": route}, data=payload, files=files, timeout=25, allow_redirects=True)
        if expected is not None:
            check(f"POST {route} status {expected}", response.status_code == expected, f"got {response.status_code} {response.url}")
        return response

    def login(self, email: str, password: str, succeeds: bool = True) -> requests.Response:
        self.csrf("login")
        response = self.post("login-submit", {"email": email, "password": password, "return_route": "login"})
        if succeeds:
            require(f"Login {email}", "r=dashboard" in response.url and "Welcome back" in response.text, response.url)
        else:
            check(f"Login rejected {email}", "r=dashboard" not in response.url, response.url)
        return response

    def logout(self) -> None:
        if not self.token_value:
            self.csrf("dashboard")
        self.post("logout", {})


def register_student(client: Client, name: str, email: str, roll: str, year: int = 2027, cgpa: str = "8.40") -> requests.Response:
    client.csrf("register")
    return client.post("register-submit", {
        "return_route": "register", "role": "student", "name": name, "email": email,
        "phone": "9876543210", "password": "Student@123", "password_confirmation": "Student@123",
        "roll_number": roll, "branch": "CSE", "graduation_year": str(year), "cgpa": cgpa,
        "skills": "PHP, MySQL, accessible design", "bio": "Fictional HTTP workflow student.",
    })


def job_payload(drive_id: int, title: str) -> dict:
    return {
        "return_route": "recruiter-job-form", "drive_id": str(drive_id), "title": title,
        "location": "Tirupati", "job_type": "full_time", "work_mode": "hybrid",
        "min_cgpa": "7.00", "eligible_branches[]": ["CSE", "IT"], "graduation_year": "2027",
        "openings": "2", "salary_min": "5.00", "salary_max": "7.00",
        "description": "A fictional graduate engineering opportunity created by the HTTP workflow test.",
        "requirements": "PHP, MySQL, communication and a strong fictional portfolio.",
        "deadline": (datetime.now() + timedelta(days=20)).strftime("%Y-%m-%d"),
    }


def main() -> int:
    print(f"CampusConnect HTTP workflows against {BASE}; suffix {SUFFIX}")
    public = Client()
    response = public.get("home", 200)
    check("Public home branding", "CampusConnect" in response.text and "campus-hero.jpg" in response.text)
    check("Security headers", response.headers.get("X-Content-Type-Options") == "nosniff" and "default-src 'self'" in response.headers.get("Content-Security-Policy", ""))
    response = public.get("drives", 200)
    check("Approved jobs public", "Graduate Software Engineer" in response.text)
    check("Pending jobs private", "Talent Acquisition Associate" not in response.text)
    response = public.get("dashboard")
    check("Private dashboard redirects to login", "r=login" in response.url, response.url)
    response = public.get("does-not-exist", 404)
    check("Unknown route is 404", "404" in response.text)
    response = public.http.put(INDEX, params={"r": "home"}, timeout=10)
    check("Unsupported method is 405", response.status_code == 405 and response.headers.get("Allow") == "GET", str(response.status_code))
    response = public.http.post(INDEX, params={"r": "login-submit"}, data={"email": "aarav@student.local"}, timeout=10)
    check("Missing CSRF is 419", response.status_code == 419, str(response.status_code))
    public.login("admin@campusconnect.local' --", "Admin@123", False)
    check("SQL injection login does not bypass", "r=login" in public.http.get(INDEX, params={"r": "login"}).url)

    # Seed student security and private resume checks.
    aarav = Client()
    aarav.login("aarav@student.local", "Student@123")
    aarav.get("admin-users", 403)
    aarav.get("application", 404, id=3)
    response = aarav.get("resume", 200, id=1)
    check("Own PDF resume downloads", response.headers.get("Content-Type") == "application/pdf" and response.content.startswith(b"%PDF-"))
    aarav.get("resume", 404, id=2)
    response = aarav.http.get(BASE + "/storage/resumes/seed-aarav.pdf", timeout=10)
    check("Storage is outside public document root", response.status_code == 404, str(response.status_code))
    response = aarav.post("student-apply", {"return_route": "job", "return_id": 1, "job_id": 1, "cover_letter": "Duplicate"}, token_route="job", expected=200)
    check("Duplicate application rejected", "already applied" in response.text)
    response = aarav.post("resume-upload", {"return_route": "profile"}, token_route="profile", files={"resume": ("fake.pdf", b"this is not a PDF" * 30, "application/pdf")})
    check("Invalid PDF upload rejected", "valid PDF" in response.text)
    pdf = open(os.path.join(os.path.dirname(__file__), "..", "database", "seed-resumes", "seed-aarav.pdf"), "rb").read()
    response = aarav.post("resume-upload", {"return_route": "profile"}, token_route="profile", files={"resume": ("Aarav-HTTP-Resume.pdf", pdf, "application/pdf")})
    check("Valid private PDF upload", "private PDF resume is now attached" in response.text and "Aarav-HTTP-Resume.pdf" in response.text)

    # Recruiter registration remains pending until administrator approval.
    recruiter_email = f"recruiter-{SUFFIX}@example.com"
    recruiter = Client()
    recruiter.csrf("register")
    response = recruiter.post("register-submit", {
        "return_route": "register", "role": "recruiter", "name": "HTTP Recruiter", "email": recruiter_email,
        "phone": "9876543211", "password": "Recruit@123", "password_confirmation": "Recruit@123",
        "company": "HTTP Workflow Labs", "designation": "Campus Lead", "website": "https://example.com",
        "about": "Fictional company created for end-to-end testing.",
    })
    check("Recruiter registration pending", "pending placement-office approval" in response.text)
    response = recruiter.login(recruiter_email, "Recruit@123", False)
    check("Pending recruiter cannot sign in", "awaiting placement-office approval" in response.text)

    admin = Client()
    admin.login("admin@campusconnect.local", "Admin@123")
    response = admin.get("admin-users", 200, q=recruiter_email)
    user_id = int(hidden(response.text, "user_id"))
    response = admin.post("admin-user-status", {"return_route": "admin-users", "user_id": user_id, "status": "active"}, token_route="admin-users")
    check("Administrator approves recruiter", "is now active" in response.text)
    recruiter.login(recruiter_email, "Recruit@123")

    # Administrator creates a class-of-2027 drive.
    drive_title = f"HTTP Class of 2027 Drive {SUFFIX}"
    response = admin.post("admin-drive-save", {
        "return_route": "admin-drive-form", "title": drive_title,
        "description": "Fictional drive created for the complete HTTP recruitment workflow test.",
        "start_date": datetime.now().strftime("%Y-%m-%d"),
        "end_date": (datetime.now() + timedelta(days=90)).strftime("%Y-%m-%d"), "status": "open",
    }, token_route="admin-drive-form")
    check("Administrator creates drive", "saved" in response.text and drive_title in response.text)
    drive_id = None
    for row in re.findall(r"<tr>(.*?)</tr>", response.text, re.S):
        if drive_title in row:
            match = re.search(r"admin-drive-form&amp;id=(\d+)", row)
            if match:
                drive_id = int(match.group(1))
    require("Created drive ID is discoverable", drive_id is not None)

    # Recruiter submits a job; student cannot see it before approval.
    job_title = f"HTTP Graduate Engineer {SUFFIX}"
    response = recruiter.post("recruiter-job-save", job_payload(drive_id, job_title), token_route="recruiter-job-form")
    job_id = query_id(response)
    check("Recruiter job starts pending", "r=job" in response.url and "Pending" in response.text)
    student_email = f"student-{SUFFIX}@example.com"
    student = Client()
    response = register_student(student, "HTTP Student", student_email, f"HTTP-{SUFFIX}")
    check("Student registration succeeds", "profile is ready" in response.text)
    student.login(student_email, "Student@123")
    student.get("job", 404, id=job_id)
    response = admin.post("admin-job-review", {"return_route": "job", "return_id": job_id, "job_id": job_id, "decision": "rejected", "note": ""}, token_route="job")
    check("Job rejection requires a reason", "Add a reason" in response.text)
    response = admin.post("admin-job-review", {"return_route": "job", "return_id": job_id, "job_id": job_id, "decision": "approved", "note": "Approved HTTP workflow demo."}, token_route="job")
    check("Administrator approves job", "approved" in response.text and "Approved" in response.text)

    # New student uploads a resume and applies; an older student fails the year rule.
    response = student.post("resume-upload", {"return_route": "profile"}, token_route="profile", files={"resume": ("HTTP-Student-Resume.pdf", pdf, "application/pdf")})
    check("New student resume attached", "private PDF resume is now attached" in response.text)
    response = aarav.get("job", 200, id=job_id)
    check("Ineligible year explained", "Requirements unmet" in response.text and "Graduation year" in response.text)
    response = aarav.post("student-apply", {"return_route": "job", "return_id": job_id, "job_id": job_id, "cover_letter": "Wrong year"}, token_route="job")
    check("Server rejects graduation-year mismatch", "graduation year" in response.text)
    response = student.post("student-apply", {"return_route": "job", "return_id": job_id, "job_id": job_id, "cover_letter": "I am excited about this fictional engineering role."}, token_route="job")
    application_id = query_id(response)
    check("Eligible student application succeeds", "r=application" in response.url and "Applied" in response.text)
    reference_match = re.search(r'<h1 class="mono">(CMP-APP-[^<]+)</h1>', response.text)
    require("Application reference is visible", reference_match is not None)
    application_reference = reference_match.group(1)
    response = student.post("student-apply", {"return_route": "job", "return_id": job_id, "job_id": job_id}, token_route="job")
    check("Duplicate HTTP application rejected", "already applied" in response.text)

    # Ownership checks against the new private resume and recruiter pipeline.
    resume_match = re.search(r"resume&amp;id=(\d+)", student.get("profile", 200).text)
    require("New resume ID is discoverable", resume_match is not None)
    new_resume_id = int(resume_match.group(1))
    seed_recruiter = Client()
    seed_recruiter.login("talent@nexora.local", "Recruit@123")
    seed_recruiter.get("resume", 404, id=new_resume_id)
    seed_recruiter.get("application", 404, id=application_id)
    recruiter.get("resume", 200, id=new_resume_id)

    # Shortlist, schedule, complete, offer and accept.
    response = recruiter.post("recruiter-application-review", {"return_route": "application", "return_id": application_id, "application_id": application_id, "decision": "shortlisted", "note": "Strong HTTP workflow profile."}, token_route="application")
    check("Recruiter shortlists candidate", "marked shortlisted" in response.text)
    start = datetime.now() + timedelta(days=2)
    start = start.replace(hour=10, minute=0, second=0, microsecond=0)
    end = start + timedelta(hours=1)
    response = recruiter.post("recruiter-interview-schedule", {
        "return_route": "application", "return_id": application_id, "application_id": application_id,
        "panel_name": "HTTP Panel", "panel_email": f"panel-{SUFFIX}@example.com",
        "start_at": start.strftime("%Y-%m-%dT%H:%M"), "end_at": end.strftime("%Y-%m-%dT%H:%M"),
        "mode": "online", "location": "Fictional HTTP meeting room",
    }, token_route="application")
    check("Conflict-checked interview scheduled", "scheduled without panel or student conflicts" in response.text and "Interview Scheduled" in response.text)
    response = student.get("application", 200, id=application_id)
    check("Student sees interview details", "HTTP Panel" in response.text and "Fictional HTTP meeting room" in response.text)
    interview_id = int(hidden(recruiter.get("application", 200, id=application_id).text, "interview_id"))
    response = recruiter.post("recruiter-interview-update", {
        "return_route": "application", "return_id": application_id, "application_id": application_id,
        "interview_id": interview_id, "status": "completed", "feedback": "Strong fictional technical discussion.",
    }, token_route="application")
    check("Interview completion moves application", "marked completed" in response.text and "Interviewed" in response.text)
    response = recruiter.post("recruiter-offer-create", {
        "return_route": "application", "return_id": application_id, "application_id": application_id,
        "title": job_title, "package": "6.50", "joining_date": (datetime.now() + timedelta(days=60)).strftime("%Y-%m-%d"),
        "note": "Fictional HTTP workflow offer only.",
    }, token_route="application")
    check("Recruiter creates offer", "sent to the student" in response.text and "Offer Pending" in response.text)
    offer_id = int(hidden(response.text, "offer_id"))
    response = student.post("student-offer-response", {"return_route": "offers", "offer_id": offer_id, "decision": "accepted"}, token_route="application")
    check("Student accepts offer", "Offer accepted" in response.text and "Accepted" in response.text)
    response = student.get("application", 200, id=application_id)
    check("Accepted offer hires application", "Hired" in response.text)
    response = recruiter.get("offers", 200, status="accepted")
    check("Recruiter sees accepted offer", str(offer_id) in hidden_all(response.text, "offer_id") or job_title in response.text)

    # Cross-recruiter mutation and method enforcement.
    response = seed_recruiter.post("recruiter-job-save", {**job_payload(drive_id, "Unauthorized edit"), "job_id": job_id, "return_id": job_id}, token_route="recruiter-job-form")
    check("Recruiter cannot edit another recruiter's job", "not found in your workspace" in response.text)
    response = student.http.get(INDEX, params={"r": "student-apply"}, timeout=10)
    check("GET on POST-only action is 405", response.status_code == 405 and response.headers.get("Allow") == "POST")

    # Public enquiry, escaped stored content, support triage and settings.
    subject = f"Demo <script>alert(1)</script> {SUFFIX}"
    response = public.post("contact-submit", {"return_route": "contact", "name": "HTTP Visitor", "email": "visitor@example.com", "phone": "9876543212", "subject": subject, "message": "Please explain this fictional placement workflow."}, token_route="contact")
    check("Public enquiry succeeds", "message has been sent" in response.text)
    response = admin.get("admin-messages", 200)
    check("Stored XSS is escaped", "<script>alert(1)</script>" not in response.text and "&lt;script&gt;alert(1)&lt;/script&gt;" in response.text)
    message_id = int(hidden(response.text, "message_id"))
    response = admin.post("admin-message-update", {"return_route": "admin-messages", "return_id": message_id, "message_id": message_id, "status": "resolved", "admin_note": "Resolved in HTTP workflow test."}, token_route="admin-messages")
    check("Administrator resolves enquiry", "Support message updated" in response.text)
    settings = {"return_route": "admin-settings", "office_name": "CampusConnect Placement Office", "support_email": "placements@campusconnect.local", "max_resume_mb": "2", "interview_duration": "60", "interview_horizon": "60", "announcement": "Educational simulation only. All records are fictional."}
    response = admin.post("admin-settings-save", {**settings, "interview_horizon": "0"}, token_route="admin-settings")
    check("Invalid settings rejected", "Check resume" in response.text)
    response = admin.post("admin-settings-save", settings, token_route="admin-settings")
    check("Valid settings saved", "Placement settings saved" in response.text)

    # CSV exports, including spreadsheet-formula neutralisation.
    formula_email = f"formula-{SUFFIX}@example.com"
    formula = Client()
    response = register_student(formula, "=1+1", formula_email, f"FORMULA-{SUFFIX}")
    check("Formula-like demo name accepted as text", "profile is ready" in response.text)
    for report_type in ["applications", "offers", "users"]:
        response = admin.get("admin-reports-export", 200, type=report_type)
        check(f"{report_type} CSV content type", response.headers.get("Content-Type", "").startswith("text/csv"))
        rows = list(csv.reader(io.StringIO(response.content.decode("utf-8-sig"))))
        check(f"{report_type} CSV has rows", len(rows) >= 2, str(len(rows)))
        if report_type == "applications":
            check("Application CSV contains new reference", any(application_reference in cell for row in rows for cell in row))
        if report_type == "users":
            formula_row = next((row for row in rows if formula_email in row), None)
            check("CSV formula prefix neutralised", formula_row is not None and formula_row[0].startswith("'="), str(formula_row))

    # Close the job, suspend the student, and verify existing sessions are re-authorised.
    response = recruiter.post("recruiter-job-close", {"return_route": "job", "return_id": job_id, "job_id": job_id}, token_route="job")
    check("Recruiter closes job", "closed to new applications" in response.text and "Closed" in response.text)
    response = admin.post("admin-user-status", {"return_route": "admin-users", "user_id": hidden(admin.get("admin-users", 200, q=student_email).text, "user_id"), "status": "suspended"}, token_route="admin-users")
    check("Administrator suspends student", "is now suspended" in response.text)
    response = student.get("dashboard")
    check("Suspended existing session loses access", "r=login" in response.url, response.url)
    response = student.login(student_email, "Student@123", False)
    check("Suspended student cannot sign in", "suspended" in response.text)

    # Password change and notification read workflow on the seed recruiter.
    response = seed_recruiter.post("password-update", {"return_route": "profile", "current_password": "Recruit@123", "password": "Recruit@123", "password_confirmation": "Recruit@123"}, token_route="profile")
    check("Password workflow validates current password", "password has been changed" in response.text)
    response = seed_recruiter.post("notifications-read", {}, token_route="notifications")
    check("Notifications marked read", "marked as read" in response.text)

    print(f"\nHTTP RESULT: {CHECKS} checks, {len(FAILURES)} failures")
    for failure in FAILURES:
        print("FAILED:", failure)
    return 1 if FAILURES else 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except Exception as exc:
        print(f"ABORTED: {exc}")
        print(f"HTTP RESULT: {CHECKS} checks, {len(FAILURES) + 1} failures")
        sys.exit(1)
