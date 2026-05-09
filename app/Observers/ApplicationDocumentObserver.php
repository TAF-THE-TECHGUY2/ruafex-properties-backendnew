<?php

namespace App\Observers;

use App\Models\ApplicationDocument;
use App\Support\LeasingWorkflowMailer;

class ApplicationDocumentObserver
{
    public function created(ApplicationDocument $document): void
    {
        if ($this->shouldSkip()) {
            return;
        }

        $document->loadMissing('application.property:id,name');

        if (! $document->application) {
            return;
        }

        app(LeasingWorkflowMailer::class)->sendDocumentUploadedConfirmation(
            $document->application,
            $document,
        );
    }

    private function shouldSkip(): bool
    {
        return app()->runningInConsole();
    }
}
