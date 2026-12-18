<?php
declare(strict_types=1);

final class AdminController
{
    public function reviewJob(): void
    {
        $admin = Auth::requireRole('admin');
        $id = filter_var($_POST['job_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) throw new DomainException('Job not found.');
        $result = (new CampusService())->reviewJob($id, (string) ($_POST['decision'] ?? ''), $admin, (string) ($_POST['note'] ?? ''));
        flash('success', 'Job ' . $result['reference'] . ' ' . $result['status'] . '.');
        redirect('job', ['id' => $id]);
    }

    public function closeJob(): void
    {
        $admin = Auth::requireRole('admin');
        $id = filter_var($_POST['job_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) throw new DomainException('Job not found.');
        $result = (new CampusService())->closeJob($id, $admin);
        flash('success', 'Job ' . $result['reference'] . ' closed.');
        redirect('job', ['id' => $id]);
    }

    public function drives(): void
    {
        $admin = Auth::requireRole('admin');
        $drives = Database::fetchAll('SELECT d.*, u.name AS creator_name, (SELECT COUNT(*) FROM jobs j WHERE j.drive_id = d.id) AS job_count, (SELECT COUNT(*) FROM applications a JOIN jobs j ON j.id = a.job_id WHERE j.drive_id = d.id) AS application_count FROM drives d JOIN users u ON u.id = d.created_by ORDER BY d.created_at DESC');
        render('admin/drives', ['pageTitle' => 'Placement drives', 'user' => $admin, 'drives' => $drives]);
    }

    public function driveForm(): void
    {
        $admin = Auth::requireRole('admin');
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $drive = $id ? Database::fetchOne('SELECT * FROM drives WHERE id = ?', [$id]) : null;
        if ($id && !$drive) { http_response_code(404); render('errors/404', ['pageTitle' => 'Drive not found', 'user' => $admin]); return; }
        render('admin/drive_form', ['pageTitle' => $drive ? 'Edit placement drive' : 'Create placement drive', 'user' => $admin, 'drive' => $drive]);
    }

    public function saveDrive(): void
    {
        $admin = Auth::requireRole('admin');
        $id = filter_var($_POST['drive_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $result = (new CampusService())->saveDrive($_POST, $id ?: null, $admin);
        logActivity($id ? 'drive_updated' : 'drive_created', $result['reference'] . ' saved', (int) $admin['id']);
        flash('success', 'Placement drive ' . $result['reference'] . ' saved.');
        redirect('admin-drives');
    }

    public function users(): void
    {
        $admin = Auth::requireRole('admin');
        $role = (string) ($_GET['role'] ?? '');
        $status = (string) ($_GET['status'] ?? '');
        $q = trim((string) ($_GET['q'] ?? ''));
        $where = ['u.role <> "admin"'];
        $params = [];
        if (in_array($role, ['student', 'recruiter'], true)) { $where[] = 'u.role = ?'; $params[] = $role; }
        if (in_array($status, ['pending', 'active', 'suspended', 'rejected'], true)) { $where[] = 'u.status = ?'; $params[] = $status; }
        if ($q !== '' && strlen($q) <= 100) { $where[] = '(u.name LIKE ? OR u.email LIKE ? OR sp.roll_number LIKE ? OR rp.company LIKE ?)'; $term = '%' . $q . '%'; array_push($params, $term, $term, $term, $term); }
        $users = Database::fetchAll('SELECT u.*, sp.roll_number, sp.branch, sp.graduation_year, sp.cgpa, rp.company, rp.designation FROM users u LEFT JOIN student_profiles sp ON sp.user_id = u.id LEFT JOIN recruiter_profiles rp ON rp.user_id = u.id WHERE ' . implode(' AND ', $where) . ' ORDER BY u.created_at DESC, u.id DESC LIMIT 200', $params);
        render('admin/users', ['pageTitle' => 'User approvals', 'user' => $admin, 'users' => $users, 'filters' => ['role' => $role, 'status' => $status, 'q' => $q]]);
    }

    public function updateUser(): void
    {
        $admin = Auth::requireRole('admin');
        $id = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) throw new DomainException('User not found.');
        $result = (new CampusService())->updateUserStatus($id, (string) ($_POST['status'] ?? ''), $admin);
        flash('success', $result['name'] . ' is now ' . $result['status'] . '.');
        redirect('admin-users');
    }

    public function reviewApplication(): void
    {
        $admin = Auth::requireRole('admin');
        $id = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) throw new DomainException('Application not found.');
        $result = (new CampusService())->reviewApplication($id, (string) ($_POST['decision'] ?? ''), $admin, (string) ($_POST['note'] ?? ''));
        flash('success', 'Application ' . $result['reference'] . ' marked ' . $result['status'] . '.');
        redirect('application', ['id' => $id]);
    }

    public function updateInterview(): void
    {
        $admin = Auth::requireRole('admin');
        $id = filter_var($_POST['interview_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) throw new DomainException('Interview not found.');
        $result = (new CampusService())->updateInterview($id, (string) ($_POST['status'] ?? ''), $admin, (string) ($_POST['feedback'] ?? ''));
        flash('success', 'Interview marked ' . $result['status'] . '.');
        redirect('application', ['id' => $result['application_id']]);
    }

    public function withdrawOffer(): void
    {
        $admin = Auth::requireRole('admin');
        $id = filter_var($_POST['offer_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) throw new DomainException('Offer not found.');
        $result = (new CampusService())->withdrawOffer($id, $admin);
        flash('success', 'Offer ' . $result['reference'] . ' withdrawn.');
        redirect('offers');
    }

    public function messages(): void
    {
        $admin = Auth::requireRole('admin');
        $selectedId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $messages = Database::fetchAll('SELECT * FROM contact_messages ORDER BY created_at DESC, id DESC LIMIT 100');
        $selected = null;
        if ($selectedId) foreach ($messages as $message) if ((int) $message['id'] === $selectedId) $selected = $message;
        if (!$selected && $messages) $selected = $messages[0];
        render('admin/messages', ['pageTitle' => 'Support inbox', 'user' => $admin, 'messages' => $messages, 'selected' => $selected]);
    }

    public function updateMessage(): void
    {
        $admin = Auth::requireRole('admin');
        $id = filter_var($_POST['message_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $status = (string) ($_POST['status'] ?? '');
        if (!$id || !in_array($status, ['new', 'in_progress', 'resolved'], true)) throw new DomainException('Invalid support message update.');
        $note = trim((string) ($_POST['admin_note'] ?? ''));
        if (strlen($note) > 1000) throw new DomainException('Administrator note cannot exceed 1000 characters.');
        $result = Database::query('UPDATE contact_messages SET status = ?, admin_note = ? WHERE id = ?', [$status, $note !== '' ? $note : null, $id]);
        if ($result->rowCount() === 0 && !Database::fetchOne('SELECT id FROM contact_messages WHERE id = ?', [$id])) throw new DomainException('Message not found.');
        logActivity('message_updated', 'Support message #' . $id . ' set to ' . $status, (int) $admin['id']);
        flash('success', 'Support message updated.');
        redirect('admin-messages', ['id' => $id]);
    }

    public function reports(): void
    {
        $admin = Auth::requireRole('admin');
        $data = $this->reportData();
        render('admin/reports', ['pageTitle' => 'Reports & insights', 'user' => $admin] + $data);
    }

    public function exportReports(): void
    {
        $admin = Auth::requireRole('admin');
        $type = (string) ($_GET['type'] ?? 'applications');
        if (!in_array($type, ['applications', 'offers', 'users'], true)) throw new DomainException('Invalid report type.');
        if ($type === 'applications') {
            $rows = Database::fetchAll('SELECT a.reference, a.status, a.created_at, j.title, j.company, s.name AS student, sp.roll_number, sp.branch, sp.cgpa FROM applications a JOIN jobs j ON j.id = a.job_id JOIN users s ON s.id = a.student_id JOIN student_profiles sp ON sp.user_id = s.id ORDER BY a.created_at DESC');
            $headers = ['Reference', 'Status', 'Applied at', 'Job', 'Company', 'Student', 'Roll number', 'Branch', 'CGPA'];
            $keys = ['reference', 'status', 'created_at', 'title', 'company', 'student', 'roll_number', 'branch', 'cgpa'];
            $filename = 'campus-applications-report.csv';
        } elseif ($type === 'offers') {
            $rows = Database::fetchAll('SELECT o.reference, o.status, o.title, o.package, o.joining_date, j.company, s.name AS student FROM offers o JOIN jobs j ON j.id = o.job_id JOIN users s ON s.id = o.student_id ORDER BY o.created_at DESC');
            $headers = ['Reference', 'Status', 'Offer', 'Package LPA', 'Joining date', 'Company', 'Student'];
            $keys = ['reference', 'status', 'title', 'package', 'joining_date', 'company', 'student'];
            $filename = 'campus-offers-report.csv';
        } else {
            $rows = Database::fetchAll('SELECT u.name, u.email, u.role, u.status, u.created_at, sp.roll_number, sp.branch, rp.company FROM users u LEFT JOIN student_profiles sp ON sp.user_id = u.id LEFT JOIN recruiter_profiles rp ON rp.user_id = u.id ORDER BY u.created_at DESC');
            $headers = ['Name', 'Email', 'Role', 'Status', 'Created at', 'Roll number', 'Branch', 'Company'];
            $keys = ['name', 'email', 'role', 'status', 'created_at', 'roll_number', 'branch', 'company'];
            $filename = 'campus-users-report.csv';
        }
        logActivity('report_exported', $type . ' CSV exported', (int) $admin['id']);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: private, no-store');
        $output = fopen('php://output', 'wb');
        fwrite($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        $writeRow = static function ($stream, array $values): void {
            fwrite($stream, implode(',', array_map(static fn(mixed $value): string => csvSafe($value), $values)) . "\r\n");
        };
        $writeRow($output, $headers);
        foreach ($rows as $row) {
            $values = [];
            foreach ($keys as $key) $values[] = $row[$key] ?? '';
            $writeRow($output, $values);
        }
        fclose($output);
        exit;
    }

    public function settings(): void
    {
        $admin = Auth::requireRole('admin');
        $settings = array_column(Database::fetchAll('SELECT * FROM settings ORDER BY setting_key'), 'setting_value', 'setting_key');
        render('admin/settings', ['pageTitle' => 'Placement settings', 'user' => $admin, 'settings' => $settings]);
    }

    public function saveSettings(): void
    {
        $admin = Auth::requireRole('admin');
        $office = requiredText($_POST['office_name'] ?? '', 'Office name', 3, 255);
        $email = strtolower(trim((string) ($_POST['support_email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) throw new DomainException('Enter a valid support email.');
        $maxResume = filter_var($_POST['max_resume_mb'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
        $duration = filter_var($_POST['interview_duration'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 15, 'max_range' => 240]]);
        $horizon = filter_var($_POST['interview_horizon'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 180]]);
        if (!$maxResume || !$duration || !$horizon) throw new DomainException('Check resume, interview duration and scheduling horizon values.');
        $announcement = requiredText($_POST['announcement'] ?? '', 'Announcement', 10, 255);
        $values = ['office_name' => $office, 'support_email' => $email, 'max_resume_mb' => (string) $maxResume, 'interview_duration' => (string) $duration, 'interview_horizon' => (string) $horizon, 'announcement' => $announcement];
        Database::transaction(function () use ($values): void {
            $statement = Database::connection()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
            foreach ($values as $key => $value) $statement->execute([$key, $value]);
        });
        logActivity('settings_updated', 'Placement settings updated', (int) $admin['id']);
        flash('success', 'Placement settings saved.');
        redirect('admin-settings');
    }

    public function activity(): void
    {
        $admin = Auth::requireRole('admin');
        $logs = Database::fetchAll('SELECT al.*, u.name AS user_name, u.email FROM activity_logs al LEFT JOIN users u ON u.id = al.user_id ORDER BY al.created_at DESC, al.id DESC LIMIT 250');
        render('admin/activity', ['pageTitle' => 'Activity log', 'user' => $admin, 'logs' => $logs]);
    }

    private function reportData(): array
    {
        $statusRows = Database::fetchAll('SELECT status, COUNT(*) AS total FROM applications GROUP BY status ORDER BY total DESC');
        $branches = Database::fetchAll('SELECT sp.branch, COUNT(a.id) AS applications, SUM(CASE WHEN a.status = "hired" THEN 1 ELSE 0 END) AS hired FROM student_profiles sp LEFT JOIN applications a ON a.student_id = sp.user_id GROUP BY sp.branch ORDER BY applications DESC, sp.branch');
        $companies = Database::fetchAll('SELECT j.company, COUNT(DISTINCT j.id) AS jobs, COUNT(a.id) AS applications, SUM(CASE WHEN a.status = "hired" THEN 1 ELSE 0 END) AS hired FROM jobs j LEFT JOIN applications a ON a.job_id = j.id GROUP BY j.company ORDER BY applications DESC, j.company');
        $monthly = [];
        for ($i = 5; $i >= 0; $i--) {
            $start = date('Y-m-01', strtotime('-' . $i . ' months'));
            $end = date('Y-m-01', strtotime($start . ' +1 month'));
            $count = (int) Database::fetchOne('SELECT COUNT(*) AS total FROM applications WHERE created_at >= ? AND created_at < ?', [$start, $end])['total'];
            $monthly[] = ['label' => date('M', strtotime($start)), 'total' => $count];
        }
        $totals = Database::fetchOne('SELECT (SELECT COUNT(*) FROM applications) AS applications, (SELECT COUNT(*) FROM applications WHERE status = "hired") AS hired, (SELECT COUNT(*) FROM offers WHERE status = "accepted") AS accepted_offers, (SELECT COUNT(*) FROM interviews WHERE status = "completed") AS completed_interviews, (SELECT COUNT(*) FROM users WHERE role = "student") AS students, (SELECT COUNT(*) FROM users WHERE role = "recruiter" AND status = "active") AS recruiters');
        return ['statusRows' => $statusRows, 'branches' => $branches, 'companies' => $companies, 'monthly' => $monthly, 'totals' => $totals];
    }
}
