<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Feedback;
use App\Support\FeedbackAccess;
use Illuminate\Support\Facades\Storage;

class FeedbackAttachmentController extends Controller
{
    public function __invoke(Feedback $feedback)
    {
        abort_unless(FeedbackAccess::review(auth()->user()), 403);
        abort_if(preg_match('/super[ -]admin/i', $feedback->submitted_role), 404);
        $path = $feedback->attachment_path;
        abort_unless($path && str_starts_with($path, 'feedback/') && ! str_contains($path, '..') && Storage::disk('local')->exists($path), 404);
        return Storage::disk('local')->download($path, $feedback->attachment_name ?: 'feedback-attachment', ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']);
    }
}
