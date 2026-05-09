<?php

namespace App\Observers;

use App\Models\Application;
use App\Support\LeasingWorkflowMailer;

class ApplicationObserver
{
    public function created(Application $application): void
    {
        if ($this->shouldSkip()) {
            return;
        }

        if (! in_array($application->status, [
            Application::STATUS_SUBMITTED,
            Application::STATUS_DOCS_REQUIRED,
            Application::STATUS_UNDER_REVIEW,
        ], true)) {
            return;
        }

        $mailer = app(LeasingWorkflowMailer::class);

        $mailer->sendApplicationSubmitted($application);
        $mailer->sendNewApplicationAlert($application);
    }

    private function shouldSkip(): bool
    {
        return app()->runningInConsole();
    }
}
