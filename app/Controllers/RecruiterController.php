<?php
declare(strict_types=1);

final class RecruiterController
{
    public function jobForm(): void
    {
        $user = Auth::requireRole('recruiter');
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $job = null;
        if ($id) {
            $job = Database::fetchOne('SELECT * FROM jobs WHERE id = ? AND recruiter_id = ?', [$id, $user['id']]);
            if (!$job) { http_response_code(404); render('errors/404', ['pageTitle' => 'Job not found', 'user' => $user]); return; }
            if (!in_array($job['status'], ['pending', 'approved'], true)) throw new DomainException('Only pending or approved jobs can be edited.');
        }
        $drives = Database::fetchAll('SELECT * FROM drives WHERE status = "open" AND end_date >= CURRENT_DATE ORDER BY end_date');
        $profile = Database::fetchOne('SELECT * FROM recruiter_profiles WHERE user_id = ?', [$user['id']]);
        render('recruiter/job_form', ['pageTitle' => $job ? 'Edit job' : 'Create a job', 'user' => $user, 'job' => $job, 'drives' => $drives, 'profile' => $profile]);
    }

    public function saveJob(): void
    {
        $user = Auth::requireRole('recruiter');
        $service = new CampusService();
        $id = filter_var($_POST['job_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $result = $id ? $service->updateJob($id, $_POST, $user) : $service->createJob($_POST, $user);
        logActivity($id ? 'job_updated' : 'job_created', $result['reference'] . ' submitted for approval', (int) $user['id']);
        flash('success', 'Job ' . $result['reference'] . ' submitted for placement-office approval.');
        redirect('job', ['id' => $result['id']]);
    }

    public function closeJob(): void
    {
        $user = Auth::requireRole('recruiter');
        $id = filter_var($_POST['job_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) throw new DomainException('Job not found.');
        $result = (new CampusService())->closeJob($id, $user);
        logActivity('job_closed', $result['reference'] . ' closed', (int) $user['id']);
        flash('success', 'Job closed to new applications.');
        redirect('job', ['id' => $id]);
    }

    public function reviewApplication(): void
    {
        $user = Auth::requireRole('recruiter');
        $id = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) throw new DomainException('Application not found.');
        $result = (new CampusService())->reviewApplication($id, (string) ($_POST['decision'] ?? ''), $user, (string) ($_POST['note'] ?? ''));
        flash('success', 'Application ' . $result['reference'] . ' marked ' . $result['status'] . '.');
        redirect('application', ['id' => $id]);
    }

    public function scheduleInterview(): void
    {
        $user = Auth::requireRole('recruiter');
        $id = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) throw new DomainException('Application not found.');
        $result = (new CampusService())->scheduleInterview($id, $_POST, $user);
        logActivity('interview_scheduled', $result['reference'] . ' scheduled', (int) $user['id']);
        flash('success', 'Interview ' . $result['reference'] . ' scheduled without panel or student conflicts.');
        redirect('application', ['id' => $id]);
    }

    public function updateInterview(): void
    {
        $user = Auth::requireRole('recruiter');
        $id = filter_var($_POST['interview_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) throw new DomainException('Interview not found.');
        $result = (new CampusService())->updateInterview($id, (string) ($_POST['status'] ?? ''), $user, (string) ($_POST['feedback'] ?? ''));
        flash('success', 'Interview marked ' . $result['status'] . '.');
        redirect('application', ['id' => $result['application_id']]);
    }

    public function createOffer(): void
    {
        $user = Auth::requireRole('recruiter');
        $id = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) throw new DomainException('Application not found.');
        $result = (new CampusService())->createOffer($id, $_POST, $user);
        logActivity('offer_created', $result['reference'] . ' created', (int) $user['id']);
        flash('success', 'Offer ' . $result['reference'] . ' sent to the student.');
        redirect('application', ['id' => $id]);
    }

    public function withdrawOffer(): void
    {
        $user = Auth::requireRole('recruiter');
        $id = filter_var($_POST['offer_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) throw new DomainException('Offer not found.');
        $result = (new CampusService())->withdrawOffer($id, $user);
        logActivity('offer_withdrawn', $result['reference'] . ' withdrawn', (int) $user['id']);
        flash('success', 'Pending offer withdrawn.');
        redirect('offers');
    }
}
