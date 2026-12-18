<?php
declare(strict_types=1);

final class CampusService
{
    public function createJob(array $input, array $recruiter): array
    {
        $data = $this->jobData($input, $recruiter);
        return Database::transaction(function () use ($data, $recruiter): array {
            $this->lockUser((int) $recruiter['id'], 'recruiter', true);
            $drive = Database::fetchOne('SELECT * FROM drives WHERE id = ? FOR UPDATE', [$data['drive_id']]);
            if (!$drive || $drive['status'] !== 'open') throw new DomainException('Choose an open placement drive.');
            $reference = $this->reference('JOB', 'jobs');
            $id = Database::insert('INSERT INTO jobs (reference, drive_id, recruiter_id, title, company, location, job_type, work_mode, min_cgpa, eligible_branches, graduation_year, openings, salary_min, salary_max, description, requirements, deadline) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$reference, $data['drive_id'], $recruiter['id'], $data['title'], $data['company'], $data['location'], $data['job_type'], $data['work_mode'], $data['min_cgpa'], $data['eligible_branches'], $data['graduation_year'], $data['openings'], $data['salary_min'], $data['salary_max'], $data['description'], $data['requirements'], $data['deadline']]);
            notifyAdmins('Job approval requested', $reference . ' · ' . $data['title'] . ' was submitted by ' . $data['company'] . '.');
            return ['id' => $id, 'reference' => $reference, 'status' => 'pending'];
        });
    }

    public function updateJob(int $id, array $input, array $recruiter): array
    {
        $data = $this->jobData($input, $recruiter);
        return Database::transaction(function () use ($id, $data, $recruiter): array {
            $existing = Database::fetchOne('SELECT * FROM jobs WHERE id = ?', [$id]);
            if (!$existing) throw new DomainException('Job not found.');
            $this->lockUser((int) $existing['recruiter_id'], 'recruiter', true);
            $job = Database::fetchOne('SELECT * FROM jobs WHERE id = ? FOR UPDATE', [$id]);
            if ((int) $job['recruiter_id'] !== (int) $recruiter['id']) throw new DomainException('Job not found in your workspace.');
            if (!in_array($job['status'], ['pending', 'approved'], true)) throw new DomainException('Only pending or approved jobs can be edited.');
            $drive = Database::fetchOne('SELECT * FROM drives WHERE id = ? FOR UPDATE', [$data['drive_id']]);
            if (!$drive || $drive['status'] !== 'open') throw new DomainException('Choose an open placement drive.');
            Database::query('UPDATE jobs SET drive_id = ?, title = ?, company = ?, location = ?, job_type = ?, work_mode = ?, min_cgpa = ?, eligible_branches = ?, graduation_year = ?, openings = ?, salary_min = ?, salary_max = ?, description = ?, requirements = ?, deadline = ?, status = "pending", admin_note = NULL WHERE id = ?', [$data['drive_id'], $data['title'], $data['company'], $data['location'], $data['job_type'], $data['work_mode'], $data['min_cgpa'], $data['eligible_branches'], $data['graduation_year'], $data['openings'], $data['salary_min'], $data['salary_max'], $data['description'], $data['requirements'], $data['deadline'], $id]);
            notifyAdmins('Job revision submitted', $job['reference'] . ' was edited and now needs another approval.');
            return ['id' => $id, 'reference' => $job['reference'], 'status' => 'pending'];
        });
    }

    public function reviewJob(int $id, string $decision, array $admin, string $note): array
    {
        if (!in_array($decision, ['approved', 'rejected'], true)) throw new DomainException('Invalid job decision.');
        $note = trim($note);
        if (strlen($note) > 500) throw new DomainException('Administrator note cannot exceed 500 characters.');
        if ($decision === 'rejected' && strlen($note) < 3) throw new DomainException('Add a reason when rejecting a job.');
        $result = Database::transaction(function () use ($id, $decision, $admin, $note): array {
            $existing = Database::fetchOne('SELECT * FROM jobs WHERE id = ?', [$id]);
            if (!$existing) throw new DomainException('Job not found.');
            $recruiter = $this->lockUser((int) $existing['recruiter_id'], 'recruiter', false);
            $job = Database::fetchOne('SELECT * FROM jobs WHERE id = ? FOR UPDATE', [$id]);
            if ($job['status'] === $decision) return ['id' => $id, 'reference' => $job['reference'], 'status' => $decision, 'duplicate' => true];
            if ($job['status'] !== 'pending') throw new DomainException('Only a pending job can be reviewed.');
            if ($decision === 'approved' && $recruiter['status'] !== 'active') throw new DomainException('Approve the recruiter profile before approving this job.');
            Database::query('UPDATE jobs SET status = ?, admin_note = ? WHERE id = ?', [$decision, $note !== '' ? $note : null, $id]);
            notifyUser((int) $job['recruiter_id'], 'Job ' . statusLabel($decision), $job['reference'] . ' · ' . $job['title'] . ' was ' . $decision . '.', $decision === 'approved' ? 'success' : 'danger');
            return ['id' => $id, 'reference' => $job['reference'], 'status' => $decision, 'duplicate' => false];
        });
        logActivity('job_' . $decision, $result['reference'] . ' set to ' . $decision, (int) $admin['id']);
        return $result;
    }

    public function closeJob(int $id, array $actor): array
    {
        return Database::transaction(function () use ($id, $actor): array {
            $existing = Database::fetchOne('SELECT * FROM jobs WHERE id = ?', [$id]);
            if (!$existing) throw new DomainException('Job not found.');
            $this->lockUser((int) $existing['recruiter_id'], 'recruiter', false);
            $job = Database::fetchOne('SELECT * FROM jobs WHERE id = ? FOR UPDATE', [$id]);
            if ($actor['role'] !== 'admin' && (int) $job['recruiter_id'] !== (int) $actor['id']) throw new DomainException('Job not found in your workspace.');
            if ($job['status'] === 'closed') return ['id' => $id, 'reference' => $job['reference'], 'status' => 'closed', 'duplicate' => true];
            if (!in_array($job['status'], ['pending', 'approved'], true)) throw new DomainException('This job cannot be closed.');
            Database::query('UPDATE jobs SET status = "closed" WHERE id = ?', [$id]);
            return ['id' => $id, 'reference' => $job['reference'], 'status' => 'closed', 'duplicate' => false];
        });
    }

    public function saveDrive(array $input, ?int $id, array $admin): array
    {
        $title = requiredText($input['title'] ?? '', 'Drive title', 3, 150);
        $description = requiredText($input['description'] ?? '', 'Description', 10, 5000);
        $start = (string) ($input['start_date'] ?? '');
        $end = (string) ($input['end_date'] ?? '');
        if (!validDate($start) || !validDate($end) || $end < $start) throw new DomainException('Enter a valid drive date range.');
        $status = (string) ($input['status'] ?? 'draft');
        if (!in_array($status, ['draft', 'open', 'closed'], true)) throw new DomainException('Choose a valid drive status.');
        if ($status === 'open' && $end < date('Y-m-d')) throw new DomainException('An open drive cannot have a past end date.');
        return Database::transaction(function () use ($id, $title, $description, $start, $end, $status, $admin): array {
            if ($id) {
                $drive = Database::fetchOne('SELECT * FROM drives WHERE id = ? FOR UPDATE', [$id]);
                if (!$drive) throw new DomainException('Drive not found.');
                Database::query('UPDATE drives SET title = ?, description = ?, start_date = ?, end_date = ?, status = ? WHERE id = ?', [$title, $description, $start, $end, $status, $id]);
                return ['id' => $id, 'reference' => $drive['reference'], 'status' => $status];
            }
            $reference = $this->reference('DRIVE', 'drives');
            $newId = Database::insert('INSERT INTO drives (reference, title, description, start_date, end_date, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)', [$reference, $title, $description, $start, $end, $status, $admin['id']]);
            return ['id' => $newId, 'reference' => $reference, 'status' => $status];
        });
    }

    public function apply(int $jobId, array $input, array $student): array
    {
        $cover = trim((string) ($input['cover_letter'] ?? ''));
        if (strlen($cover) > 2000) throw new DomainException('Cover letter cannot exceed 2000 characters.');
        try {
            return Database::transaction(function () use ($jobId, $cover, $student): array {
                $existing = Database::fetchOne('SELECT * FROM jobs WHERE id = ?', [$jobId]);
                if (!$existing) throw new DomainException('Job not found.');
                $this->lockUser((int) $existing['recruiter_id'], 'recruiter', true);
                $this->lockUser((int) $student['id'], 'student', true);
                $job = Database::fetchOne('SELECT * FROM jobs WHERE id = ? FOR UPDATE', [$jobId]);
                $drive = Database::fetchOne('SELECT * FROM drives WHERE id = ? FOR UPDATE', [$job['drive_id']]);
                $profile = Database::fetchOne('SELECT * FROM student_profiles WHERE user_id = ?', [$student['id']]);
                $this->assertEligible($job, $drive, $profile, (int) $student['id']);
                if (Database::fetchOne('SELECT id FROM applications WHERE job_id = ? AND student_id = ?', [$jobId, $student['id']])) throw new DomainException('You have already applied to this job.');
                $reference = $this->reference('APP', 'applications');
                $id = Database::insert('INSERT INTO applications (reference, job_id, student_id, recruiter_id, resume_id, cover_letter) VALUES (?, ?, ?, ?, ?, ?)', [$reference, $jobId, $student['id'], $job['recruiter_id'], $profile['resume_id'], $cover !== '' ? $cover : null]);
                $this->event($id, 'applied', 'Application submitted with the current demo resume', (int) $student['id']);
                notifyUser((int) $job['recruiter_id'], 'New application', $reference . ' was submitted by ' . $student['name'] . ' for ' . $job['title'] . '.', 'info');
                notifyAdmins('New application', $reference . ' · ' . $job['title'] . ' · ' . $student['name']);
                return ['id' => $id, 'reference' => $reference, 'status' => 'applied'];
            });
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') throw new DomainException('This application or reference already exists.');
            throw $exception;
        }
    }

    public function withdrawApplication(int $id, array $student): array
    {
        return Database::transaction(function () use ($id, $student): array {
            [$application] = $this->lockApplication($id, false, true);
            $this->assertActor($application, $student);
            if (!in_array($application['status'], ['applied', 'shortlisted'], true)) throw new DomainException('Only applied or shortlisted applications can be withdrawn.');
            Database::query('UPDATE applications SET status = "withdrawn" WHERE id = ?', [$id]);
            $this->event($id, 'withdrawn', 'Application withdrawn by student', (int) $student['id']);
            notifyUser((int) $application['recruiter_id'], 'Application withdrawn', $application['reference'] . ' was withdrawn by the student.', 'warning');
            return ['id' => $id, 'reference' => $application['reference'], 'status' => 'withdrawn'];
        });
    }

    public function reviewApplication(int $id, string $decision, array $actor, string $note): array
    {
        if (!in_array($decision, ['shortlisted', 'rejected'], true)) throw new DomainException('Invalid application decision.');
        $note = trim($note);
        if (strlen($note) > 500) throw new DomainException('Recruiter note cannot exceed 500 characters.');
        if ($decision === 'rejected' && strlen($note) < 3) throw new DomainException('Add a clear note when rejecting an application.');
        $result = Database::transaction(function () use ($id, $decision, $actor, $note): array {
            [$application] = $this->lockApplication($id, true, false);
            $this->assertActor($application, $actor);
            if ($application['status'] === $decision) return ['id' => $id, 'reference' => $application['reference'], 'status' => $decision, 'duplicate' => true];
            $allowed = $decision === 'shortlisted' ? ['applied'] : ['applied', 'shortlisted', 'interviewed'];
            if (!in_array($application['status'], $allowed, true)) throw new DomainException('This application cannot move to ' . $decision . ' from ' . $application['status'] . '.');
            if ($application['status'] === 'interview_scheduled' && $this->activeInterview($id)) throw new DomainException('Cancel the scheduled interview before rejecting this application.');
            if ($application['status'] === 'offer_pending' && $this->pendingOffer($id)) throw new DomainException('Withdraw the pending offer before rejecting this application.');
            Database::query('UPDATE applications SET status = ?, recruiter_note = ? WHERE id = ?', [$decision, $note !== '' ? $note : null, $id]);
            $this->event($id, $decision, $note !== '' ? $note : 'Application ' . $decision . ' by recruiter', (int) $actor['id']);
            notifyUser((int) $application['student_id'], 'Application ' . statusLabel($decision), $application['reference'] . ': ' . ($note !== '' ? $note : 'Your application was ' . $decision . '.'), $decision === 'shortlisted' ? 'success' : 'danger');
            return ['id' => $id, 'reference' => $application['reference'], 'status' => $decision, 'duplicate' => false];
        });
        logActivity('application_' . $decision, $result['reference'] . ' set to ' . $decision, (int) $actor['id']);
        return $result;
    }

    public function scheduleInterview(int $applicationId, array $input, array $actor): array
    {
        $data = $this->interviewData($input);
        try {
            return Database::transaction(function () use ($applicationId, $data, $actor): array {
                // Serialise slot creation so two different applications cannot book overlapping panels.
                $scheduleLock = Database::fetchOne('SELECT setting_value FROM settings WHERE setting_key = "interview_duration" FOR UPDATE');
                if (!$scheduleLock) throw new DomainException('Interview settings are unavailable.');
                [$application, $job] = $this->lockApplication($applicationId, true, true);
                $this->assertActor($application, $actor);
                if ($application['status'] !== 'shortlisted') throw new DomainException('Shortlist the application before scheduling an interview.');
                if ($this->activeInterview($applicationId)) throw new DomainException('This application already has a scheduled interview.');
                $start = $data['start_at'];
                $end = $data['end_at'];
                Database::query('INSERT INTO interview_slots (panel_email, start_at, end_at, status) VALUES (?, ?, ?, "available") ON DUPLICATE KEY UPDATE panel_email = interview_slots.panel_email', [$data['panel_email'], $start, $end]);
                $slot = Database::fetchOne('SELECT * FROM interview_slots WHERE panel_email = ? AND start_at = ? FOR UPDATE', [$data['panel_email'], $start]);
                if (!$slot || $slot['status'] !== 'available' || $slot['active_interview_id'] !== null) throw new DomainException('This panel already has an interview at that time.');
                $overlap = Database::fetchOne('SELECT id, reference FROM interviews WHERE student_id = ? AND status = "scheduled" AND start_at < ? AND end_at > ? LIMIT 1', [$application['student_id'], $end, $start]);
                if ($overlap) throw new DomainException('The student already has an overlapping interview: ' . $overlap['reference'] . '.');
                $panelOverlap = Database::fetchOne('SELECT id, reference FROM interviews WHERE panel_email = ? AND status = "scheduled" AND start_at < ? AND end_at > ? LIMIT 1', [$data['panel_email'], $end, $start]);
                if ($panelOverlap) throw new DomainException('This panel already has an overlapping interview: ' . $panelOverlap['reference'] . '.');
                $reference = $this->reference('INT', 'interviews');
                $id = Database::insert('INSERT INTO interviews (reference, application_id, job_id, student_id, recruiter_id, slot_id, start_at, end_at, mode, location, panel_name, panel_email, scheduled_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$reference, $applicationId, $job['id'], $application['student_id'], $application['recruiter_id'], $slot['id'], $start, $end, $data['mode'], $data['location'], $data['panel_name'], $data['panel_email'], $actor['id']]);
                Database::query('UPDATE interview_slots SET status = "booked", active_interview_id = ? WHERE id = ?', [$id, $slot['id']]);
                Database::query('UPDATE applications SET status = "interview_scheduled" WHERE id = ?', [$applicationId]);
                $this->event($applicationId, 'interview_scheduled', $reference . ' scheduled for ' . formatDateTime($start), (int) $actor['id']);
                notifyUser((int) $application['student_id'], 'Interview scheduled', $reference . ' is scheduled for ' . formatDateTime($start) . '.', 'info');
                return ['id' => $id, 'reference' => $reference, 'status' => 'scheduled'];
            });
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') throw new DomainException('The interview slot changed. Refresh and try again.');
            throw $exception;
        }
    }

    public function updateInterview(int $id, string $status, array $actor, string $feedback): array
    {
        if (!in_array($status, ['completed', 'cancelled', 'no_show'], true)) throw new DomainException('Invalid interview status.');
        $feedback = trim($feedback);
        if (strlen($feedback) > 2000) throw new DomainException('Interview feedback cannot exceed 2000 characters.');
        $result = Database::transaction(function () use ($id, $status, $actor, $feedback): array {
            $existing = Database::fetchOne('SELECT application_id FROM interviews WHERE id = ?', [$id]);
            if (!$existing) throw new DomainException('Interview not found.');
            [$application] = $this->lockApplication((int) $existing['application_id'], true, false);
            $this->assertActor($application, $actor);
            $interview = Database::fetchOne('SELECT * FROM interviews WHERE id = ? FOR UPDATE', [$id]);
            if ($interview['status'] === $status) return ['id' => $id, 'reference' => $interview['reference'], 'status' => $status, 'application_id' => (int) $application['id'], 'duplicate' => true];
            if ($interview['status'] !== 'scheduled') throw new DomainException('This interview is already closed.');
            $slot = Database::fetchOne('SELECT * FROM interview_slots WHERE id = ? FOR UPDATE', [$interview['slot_id']]);
            Database::query('UPDATE interviews SET status = ?, feedback = ? WHERE id = ?', [$status, $feedback !== '' ? $feedback : null, $id]);
            if ($slot) Database::query('UPDATE interview_slots SET status = "available", active_interview_id = NULL WHERE id = ?', [$slot['id']]);
            $applicationStatus = $status === 'completed' ? 'interviewed' : 'shortlisted';
            Database::query('UPDATE applications SET status = ? WHERE id = ?', [$applicationStatus, $application['id']]);
            $this->event((int) $application['id'], $applicationStatus, $interview['reference'] . ' marked ' . $status . ($feedback !== '' ? ': ' . $feedback : ''), (int) $actor['id']);
            notifyUser((int) $application['student_id'], 'Interview ' . statusLabel($status), $interview['reference'] . ' was marked ' . $status . '.', $status === 'completed' ? 'success' : 'warning');
            return ['id' => $id, 'reference' => $interview['reference'], 'status' => $status, 'application_id' => (int) $application['id'], 'duplicate' => false];
        });
        logActivity('interview_' . $status, $result['reference'] . ' set to ' . $status, (int) $actor['id']);
        return $result;
    }

    public function createOffer(int $applicationId, array $input, array $actor): array
    {
        $data = $this->offerData($input);
        return Database::transaction(function () use ($applicationId, $data, $actor): array {
            [$application, $job] = $this->lockApplication($applicationId, true, true);
            $this->assertActor($application, $actor);
            if ($application['status'] !== 'interviewed') throw new DomainException('Complete the interview before creating an offer.');
            if ($this->pendingOffer($applicationId)) throw new DomainException('This application already has a pending offer.');
            $this->assertOpeningAvailable($job);
            $reference = $this->reference('OFFER', 'offers');
            $id = Database::insert('INSERT INTO offers (reference, application_id, job_id, student_id, recruiter_id, title, package, joining_date, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$reference, $applicationId, $job['id'], $application['student_id'], $application['recruiter_id'], $data['title'], $data['package'], $data['joining_date'], $data['note']]);
            Database::query('UPDATE applications SET status = "offer_pending" WHERE id = ?', [$applicationId]);
            $this->event($applicationId, 'offer_pending', $reference . ' created for ' . $data['title'], (int) $actor['id']);
            notifyUser((int) $application['student_id'], 'Offer received', $reference . ' is ready for your response.', 'success');
            return ['id' => $id, 'reference' => $reference, 'status' => 'pending'];
        });
    }

    public function respondOffer(int $id, string $decision, array $student): array
    {
        if (!in_array($decision, ['accepted', 'declined'], true)) throw new DomainException('Invalid offer response.');
        return Database::transaction(function () use ($id, $decision, $student): array {
            $existing = Database::fetchOne('SELECT application_id FROM offers WHERE id = ?', [$id]);
            if (!$existing) throw new DomainException('Offer not found.');
            [$application, $job] = $this->lockApplication((int) $existing['application_id'], false, true);
            $this->assertActor($application, $student);
            $offer = Database::fetchOne('SELECT * FROM offers WHERE id = ? FOR UPDATE', [$id]);
            if ((int) $offer['student_id'] !== (int) $student['id']) throw new DomainException('Offer not found in your workspace.');
            if ($offer['status'] === $decision) return ['id' => $id, 'reference' => $offer['reference'], 'status' => $decision, 'duplicate' => true];
            if ($offer['status'] !== 'pending') throw new DomainException('This offer is already closed.');
            if ($decision === 'accepted') {
                $other = Database::fetchOne('SELECT id, reference FROM offers WHERE student_id = ? AND status = "accepted" AND id <> ? LIMIT 1 FOR UPDATE', [$student['id'], $id]);
                if ($other) throw new DomainException('You have already accepted another offer: ' . $other['reference'] . '.');
                $this->assertOpeningAvailable($job);
            }
            $applicationStatus = $decision === 'accepted' ? 'hired' : 'offer_declined';
            Database::query('UPDATE offers SET status = ?, responded_at = NOW() WHERE id = ?', [$decision, $id]);
            Database::query('UPDATE applications SET status = ? WHERE id = ?', [$applicationStatus, $application['id']]);
            $this->event((int) $application['id'], $applicationStatus, $offer['reference'] . ' ' . $decision . ' by student', (int) $student['id']);
            notifyUser((int) $application['recruiter_id'], 'Offer ' . statusLabel($decision), $offer['reference'] . ' was ' . $decision . ' by ' . $student['name'] . '.', $decision === 'accepted' ? 'success' : 'warning');
            notifyAdmins('Offer ' . $decision, $offer['reference'] . ' · ' . $student['name']);
            return ['id' => $id, 'reference' => $offer['reference'], 'status' => $decision, 'duplicate' => false];
        });
    }

    public function withdrawOffer(int $id, array $actor): array
    {
        return Database::transaction(function () use ($id, $actor): array {
            $existing = Database::fetchOne('SELECT application_id FROM offers WHERE id = ?', [$id]);
            if (!$existing) throw new DomainException('Offer not found.');
            [$application] = $this->lockApplication((int) $existing['application_id'], true, false);
            $this->assertActor($application, $actor);
            $offer = Database::fetchOne('SELECT * FROM offers WHERE id = ? FOR UPDATE', [$id]);
            if ($offer['status'] === 'withdrawn') return ['id' => $id, 'reference' => $offer['reference'], 'status' => 'withdrawn', 'duplicate' => true];
            if ($offer['status'] !== 'pending') throw new DomainException('Only a pending offer can be withdrawn.');
            Database::query('UPDATE offers SET status = "withdrawn", responded_at = NOW() WHERE id = ?', [$id]);
            Database::query('UPDATE applications SET status = "interviewed" WHERE id = ?', [$application['id']]);
            $this->event((int) $application['id'], 'interviewed', $offer['reference'] . ' withdrawn by recruiter', (int) $actor['id']);
            notifyUser((int) $application['student_id'], 'Offer withdrawn', $offer['reference'] . ' was withdrawn by the recruiter.', 'warning');
            return ['id' => $id, 'reference' => $offer['reference'], 'status' => 'withdrawn', 'duplicate' => false];
        });
    }

    public function updateUserStatus(int $id, string $status, array $admin): array
    {
        $result = Database::transaction(function () use ($id, $status, $admin): array {
            $existing = Database::fetchOne('SELECT * FROM users WHERE id = ?', [$id]);
            if (!$existing || !in_array($existing['role'], ['student', 'recruiter'], true)) throw new DomainException('User not found.');
            $allowed = $existing['role'] === 'student' ? ['active', 'suspended'] : ['active', 'suspended', 'rejected'];
            if (!in_array($status, $allowed, true)) throw new DomainException('Invalid status for this profile.');
            $user = Database::fetchOne('SELECT * FROM users WHERE id = ? FOR UPDATE', [$id]);
            Database::query('UPDATE users SET status = ? WHERE id = ?', [$status, $id]);
            if ($user['role'] === 'recruiter' && $status === 'active') Database::query('UPDATE recruiter_profiles SET approved_by = ? WHERE user_id = ?', [$admin['id'], $id]);
            notifyUser($id, 'Profile ' . statusLabel($status), 'Your CampusConnect ' . $user['role'] . ' profile is now ' . $status . '.', $status === 'active' ? 'success' : 'warning');
            return ['id' => $id, 'name' => $user['name'], 'status' => $status];
        });
        logActivity('user_' . $status, $result['name'] . ' set to ' . $status, (int) $admin['id']);
        return $result;
    }

    public function attachResume(int $studentId, string $originalName, string $storedName, string $mime, int $size): array
    {
        return Database::transaction(function () use ($studentId, $originalName, $storedName, $mime, $size): array {
            $this->lockUser($studentId, 'student', true);
            $id = Database::insert('INSERT INTO resumes (user_id, original_name, stored_name, mime, size_bytes) VALUES (?, ?, ?, ?, ?)', [$studentId, $originalName, $storedName, $mime, $size]);
            Database::query('UPDATE student_profiles SET resume_id = ? WHERE user_id = ?', [$id, $studentId]);
            return ['id' => $id, 'original_name' => $originalName, 'stored_name' => $storedName];
        });
    }

    public function eligibility(array $job, array $student): array
    {
        $profile = Database::fetchOne('SELECT * FROM student_profiles WHERE user_id = ?', [$student['id']]);
        $drive = Database::fetchOne('SELECT * FROM drives WHERE id = ?', [$job['drive_id']]);
        $resume = $profile && $profile['resume_id'] ? Database::fetchOne('SELECT id FROM resumes WHERE id = ? AND user_id = ?', [$profile['resume_id'], $student['id']]) : null;
        $hired = (int) Database::fetchOne('SELECT COUNT(*) AS total FROM applications WHERE job_id = ? AND status = "hired"', [$job['id']])['total'];
        $checks = [
            'profile' => ['label' => 'Student profile', 'value' => $profile ? $profile['roll_number'] : 'Complete your academic profile', 'passed' => (bool) $profile],
            'status' => ['label' => 'Job approval', 'value' => statusLabel($job['status']), 'passed' => $job['status'] === 'approved'],
            'drive' => ['label' => 'Placement drive', 'value' => $drive ? statusLabel($drive['status']) : 'Unavailable', 'passed' => $drive && $drive['status'] === 'open' && $drive['start_date'] <= date('Y-m-d') && $drive['end_date'] >= date('Y-m-d')],
            'deadline' => ['label' => 'Deadline', 'value' => formatDate($job['deadline']), 'passed' => $job['deadline'] >= date('Y-m-d')],
            'cgpa' => ['label' => 'CGPA', 'value' => ($profile ? $profile['cgpa'] : '0') . ' / ' . $job['min_cgpa'] . ' required', 'passed' => $profile && (float) $profile['cgpa'] >= (float) $job['min_cgpa']],
            'branch' => ['label' => 'Branch', 'value' => ($profile ? $profile['branch'] : '—') . ' · ' . $job['eligible_branches'], 'passed' => $profile && in_array($profile['branch'], branchList($job['eligible_branches']), true)],
            'year' => ['label' => 'Graduation year', 'value' => ($profile ? $profile['graduation_year'] : '—') . ' / ' . $job['graduation_year'], 'passed' => $profile && (int) $profile['graduation_year'] === (int) $job['graduation_year']],
            'resume' => ['label' => 'Current resume', 'value' => $resume ? 'PDF attached' : 'Upload a PDF resume', 'passed' => (bool) $resume],
            'openings' => ['label' => 'Positions', 'value' => max(0, (int) $job['openings'] - $hired) . ' remaining', 'passed' => $hired < (int) $job['openings']],
        ];
        return ['checks' => $checks, 'eligible' => !in_array(false, array_column($checks, 'passed'), true)];
    }

    public function findApplication(int $id, array $actor): ?array
    {
        $sql = 'SELECT a.*, j.title, j.company, j.location, j.job_type, j.work_mode, j.salary_min, j.salary_max, j.deadline, j.status AS job_status, j.openings, d.title AS drive_title, d.reference AS drive_reference, s.name AS student_name, s.email AS student_email, s.phone AS student_phone, sp.roll_number, sp.branch, sp.graduation_year, sp.cgpa, sp.skills, rp.company AS recruiter_company, rp.designation, ru.name AS recruiter_name, ru.email AS recruiter_email, res.original_name AS resume_name FROM applications a JOIN jobs j ON j.id = a.job_id JOIN drives d ON d.id = j.drive_id JOIN users s ON s.id = a.student_id JOIN student_profiles sp ON sp.user_id = s.id JOIN users ru ON ru.id = a.recruiter_id JOIN recruiter_profiles rp ON rp.user_id = ru.id LEFT JOIN resumes res ON res.id = a.resume_id WHERE a.id = ?';
        $params = [$id];
        if ($actor['role'] === 'student') { $sql .= ' AND a.student_id = ?'; $params[] = $actor['id']; }
        elseif ($actor['role'] === 'recruiter') { $sql .= ' AND a.recruiter_id = ?'; $params[] = $actor['id']; }
        return Database::fetchOne($sql, $params);
    }

    public function resumeForDownload(int $id, array $actor): array
    {
        $resume = Database::fetchOne('SELECT * FROM resumes WHERE id = ?', [$id]);
        if (!$resume) throw new DomainException('Resume not found.');
        if ($actor['role'] === 'student' && (int) $resume['user_id'] !== (int) $actor['id']) throw new DomainException('Resume not found.');
        if ($actor['role'] === 'recruiter') {
            $allowed = Database::fetchOne('SELECT id FROM applications WHERE resume_id = ? AND recruiter_id = ? LIMIT 1', [$id, $actor['id']]);
            if (!$allowed) throw new DomainException('Resume not found in your applicant pipeline.');
        }
        $path = realpath(STORAGE_PATH . '/resumes/' . basename($resume['stored_name']));
        $parent = realpath(STORAGE_PATH . '/resumes');
        if (!$path || !$parent || !str_starts_with($path, $parent . DIRECTORY_SEPARATOR) || !is_file($path)) throw new DomainException('Resume file is unavailable.');
        $resume['path'] = $path;
        return $resume;
    }

    private function assertEligible(array $job, ?array $drive, ?array $profile, int $studentId): void
    {
        if (!$profile) throw new DomainException('Complete your academic profile before applying.');
        if ($job['status'] !== 'approved') throw new DomainException('This job is not open for applications.');
        if (!$drive || $drive['status'] !== 'open' || $drive['start_date'] > date('Y-m-d') || $drive['end_date'] < date('Y-m-d')) throw new DomainException('The placement drive is not open.');
        if ($job['deadline'] < date('Y-m-d')) throw new DomainException('The application deadline has passed.');
        if ((float) $profile['cgpa'] < (float) $job['min_cgpa']) throw new DomainException('Your CGPA does not meet this job requirement.');
        if (!in_array($profile['branch'], branchList($job['eligible_branches']), true)) throw new DomainException('Your branch is not eligible for this job.');
        if ((int) $profile['graduation_year'] !== (int) $job['graduation_year']) throw new DomainException('Your graduation year does not match this drive.');
        $resume = $profile['resume_id'] ? Database::fetchOne('SELECT id FROM resumes WHERE id = ? AND user_id = ?', [$profile['resume_id'], $studentId]) : null;
        if (!$resume) throw new DomainException('Upload a current PDF resume before applying.');
        $this->assertOpeningAvailable($job);
    }

    private function assertOpeningAvailable(array $job): void
    {
        $hiredRows = Database::fetchAll('SELECT id FROM applications WHERE job_id = ? AND status = "hired" FOR UPDATE', [$job['id']]);
        if (count($hiredRows) >= (int) $job['openings']) throw new DomainException('All positions for this job have been filled.');
    }

    private function jobData(array $input, array $recruiter): array
    {
        $profile = Database::fetchOne('SELECT * FROM recruiter_profiles WHERE user_id = ?', [$recruiter['id']]);
        if (!$profile) throw new DomainException('Complete your recruiter profile first.');
        $driveId = filter_var($input['drive_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$driveId) throw new DomainException('Choose a valid placement drive.');
        $type = (string) ($input['job_type'] ?? '');
        $mode = (string) ($input['work_mode'] ?? '');
        if (!in_array($type, ['internship', 'full_time'], true) || !in_array($mode, ['onsite', 'remote', 'hybrid'], true)) throw new DomainException('Choose a valid job type and work mode.');
        $rawBranches = $input['eligible_branches'] ?? [];
        $branchValues = is_array($rawBranches) ? $rawBranches : explode(',', (string) $rawBranches);
        $branches = array_values(array_unique(array_map('strtoupper', array_filter(array_map('trim', $branchValues)))));
        $allowedBranches = ['CSE', 'IT', 'ECE', 'EEE', 'ME', 'CE'];
        if (!$branches || array_diff($branches, $allowedBranches)) throw new DomainException('Choose valid eligible branches.');
        $year = filter_var($input['graduation_year'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]);
        $openings = filter_var($input['openings'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
        if (!$year || !$openings) throw new DomainException('Enter a valid graduation year and number of openings.');
        $cgpa = $this->decimal($input['min_cgpa'] ?? '', 'Minimum CGPA', 0, 10);
        $deadline = (string) ($input['deadline'] ?? '');
        if (!validDate($deadline) || $deadline < date('Y-m-d')) throw new DomainException('Deadline must be today or a future date.');
        $salaryMin = trim((string) ($input['salary_min'] ?? ''));
        $salaryMax = trim((string) ($input['salary_max'] ?? ''));
        if (($salaryMin === '') !== ($salaryMax === '')) throw new DomainException('Enter both salary values or leave both blank.');
        $minimum = $salaryMin !== '' ? $this->decimal($salaryMin, 'Minimum salary', 0, 1000) : null;
        $maximum = $salaryMax !== '' ? $this->decimal($salaryMax, 'Maximum salary', 0, 1000) : null;
        if ($minimum !== null && $maximum < $minimum) throw new DomainException('Maximum salary must be at least the minimum salary.');
        return [
            'drive_id' => $driveId,
            'title' => requiredText($input['title'] ?? '', 'Job title', 3, 150),
            'company' => $profile['company'],
            'location' => requiredText($input['location'] ?? '', 'Location', 2, 150),
            'job_type' => $type,
            'work_mode' => $mode,
            'min_cgpa' => number_format($cgpa, 2, '.', ''),
            'eligible_branches' => implode(',', $branches),
            'graduation_year' => $year,
            'openings' => $openings,
            'salary_min' => $minimum !== null ? number_format($minimum, 2, '.', '') : null,
            'salary_max' => $maximum !== null ? number_format($maximum, 2, '.', '') : null,
            'description' => requiredText($input['description'] ?? '', 'Description', 20, 5000),
            'requirements' => requiredText($input['requirements'] ?? '', 'Requirements', 10, 5000),
            'deadline' => $deadline,
        ];
    }

    private function interviewData(array $input): array
    {
        $mode = (string) ($input['mode'] ?? '');
        if (!in_array($mode, ['online', 'onsite'], true)) throw new DomainException('Choose online or onsite interview mode.');
        $email = strtolower(trim((string) ($input['panel_email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) throw new DomainException('Enter a valid panel email.');
        $startInput = (string) ($input['start_at'] ?? '');
        $endInput = (string) ($input['end_at'] ?? '');
        if (!validDateTime($startInput) || !validDateTime($endInput)) throw new DomainException('Enter valid interview start and end times.');
        $start = new DateTime($startInput);
        $end = new DateTime($endInput);
        $horizon = max(1, min(180, (int) setting('interview_horizon', '60')));
        if ($start <= new DateTime() || $start > (new DateTime())->modify('+' . $horizon . ' days')) throw new DomainException('Interview must start in the future within ' . $horizon . ' days.');
        $minutes = ($end->getTimestamp() - $start->getTimestamp()) / 60;
        if ($minutes < 15 || $minutes > 240) throw new DomainException('Interview duration must be between 15 and 240 minutes.');
        return [
            'mode' => $mode,
            'location' => requiredText($input['location'] ?? '', 'Meeting link or venue', 3, 255),
            'panel_name' => requiredText($input['panel_name'] ?? '', 'Panel name', 2, 100),
            'panel_email' => $email,
            'start_at' => $start->format('Y-m-d H:i:s'),
            'end_at' => $end->format('Y-m-d H:i:s'),
        ];
    }

    private function offerData(array $input): array
    {
        $package = $this->decimal($input['package'] ?? '', 'Package', 0.5, 100);
        $joining = (string) ($input['joining_date'] ?? '');
        if (!validDate($joining) || $joining <= date('Y-m-d') || $joining > date('Y-m-d', strtotime('+365 days'))) throw new DomainException('Joining date must be within the next 365 days.');
        $note = trim((string) ($input['note'] ?? ''));
        if (strlen($note) > 2000) throw new DomainException('Offer note cannot exceed 2000 characters.');
        return ['title' => requiredText($input['title'] ?? '', 'Offer title', 3, 150), 'package' => number_format($package, 2, '.', ''), 'joining_date' => $joining, 'note' => $note !== '' ? $note : null];
    }

    private function decimal(mixed $value, string $label, float $minimum, float $maximum): float
    {
        $text = trim((string) $value);
        if (!preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/', $text)) throw new DomainException($label . ' must be a valid number with up to two decimals.');
        $number = (float) $text;
        if ($number < $minimum || $number > $maximum) throw new DomainException($label . ' must be between ' . $minimum . ' and ' . $maximum . '.');
        return $number;
    }

    private function lockApplication(int $id, bool $recruiterActive, bool $studentActive): array
    {
        $context = Database::fetchOne('SELECT a.*, j.recruiter_id AS job_recruiter_id FROM applications a JOIN jobs j ON j.id = a.job_id WHERE a.id = ?', [$id]);
        if (!$context) throw new DomainException('Application not found.');
        $this->lockUser((int) $context['recruiter_id'], 'recruiter', $recruiterActive);
        $this->lockUser((int) $context['student_id'], 'student', $studentActive);
        $job = Database::fetchOne('SELECT * FROM jobs WHERE id = ? FOR UPDATE', [$context['job_id']]);
        $application = Database::fetchOne('SELECT * FROM applications WHERE id = ? FOR UPDATE', [$id]);
        return [$application, $job];
    }

    private function assertActor(array $application, array $actor): void
    {
        if ($actor['role'] === 'admin') return;
        $key = $actor['role'] === 'student' ? 'student_id' : 'recruiter_id';
        if (!in_array($actor['role'], ['student', 'recruiter'], true) || (int) $application[$key] !== (int) $actor['id']) throw new DomainException('Record not found in your workspace.');
    }

    private function lockUser(int $id, string $role, bool $active): array
    {
        $user = Database::fetchOne('SELECT * FROM users WHERE id = ? FOR UPDATE', [$id]);
        if (!$user || $user['role'] !== $role || ($active && $user['status'] !== 'active')) throw new DomainException('The related profile is unavailable or inactive.');
        return $user;
    }

    private function activeInterview(int $applicationId): ?array
    {
        return Database::fetchOne('SELECT * FROM interviews WHERE application_id = ? AND status = "scheduled" LIMIT 1', [$applicationId]);
    }

    private function pendingOffer(int $applicationId): ?array
    {
        return Database::fetchOne('SELECT * FROM offers WHERE application_id = ? AND status = "pending" LIMIT 1', [$applicationId]);
    }

    private function event(int $applicationId, string $status, string $note, ?int $userId): void
    {
        Database::insert('INSERT INTO application_events (application_id, status, note, changed_by) VALUES (?, ?, ?, ?)', [$applicationId, $status, $note, $userId]);
    }

    private function reference(string $prefix, string $table): string
    {
        if (!in_array($table, ['jobs', 'drives', 'applications', 'interviews', 'offers'], true)) throw new LogicException('Invalid reference table.');
        do { $reference = 'CMP-' . $prefix . '-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4))); }
        while (Database::fetchOne("SELECT id FROM {$table} WHERE reference = ?", [$reference]));
        return $reference;
    }
}
