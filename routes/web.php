<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Builder\BuilderDashboardController;
use App\Http\Controllers\Broker\BrokerDashboardController;
use App\Http\Controllers\ChannelPartner\PartnerDashboardController;
use App\Http\Controllers\Sales\SalesDashboardController;
use App\Http\Controllers\Client\ClientDashboardController;
use App\Http\Controllers\DocumentDownloadController;
use App\Http\Controllers\ProposalViewerController;
use App\Http\Controllers\ThemeSettingsController;
use App\Livewire\Leads\LeadKanban;
use App\Livewire\Credits\CreditWallet;
use App\Livewire\Admin\AdminCredits;
use App\Livewire\Admin\WebhookLogs;
use App\Livewire\Admin\AuditLogBrowser;
use App\Livewire\Admin\OrganizationManager;
use App\Livewire\Admin\OrganizationDetail;
use App\Livewire\Admin\UserManager;
use App\Livewire\Replacement\ReplacementQueue;
use App\Livewire\Replacement\ClientReplacementHistory;
use App\Livewire\Reports\ReportsContainer;
use App\Livewire\Distribution\DistributionRuleForm;
use App\Livewire\AccountManager\AccountManagerLeads;
use App\Livewire\Admin\BackupStatus;
use App\Livewire\Admin\DevTools;
use App\Livewire\Admin\FailedJobsBrowser;
use App\Livewire\Admin\GitSync;
use App\Livewire\Admin\NotificationTemplates;
use App\Livewire\Admin\RechargeApprovalQueue;
use App\Livewire\Leads\BulkLeadUpload;
use App\Livewire\Leads\UploadHistory;
use App\Livewire\Team\PartnerTeamManager;
use App\Livewire\Team\BuilderTeamManager;
use App\Livewire\Settings\OrganizationProfile;
use App\Livewire\Settings\IntegrationsManager;
use App\Livewire\Settings\UserInvite;
use App\Livewire\Settings\LeadFilteringRules;

// Signed Public Proposal Viewer Route
Route::get('/proposals/view/{proposal}', [ProposalViewerController::class, 'view'])->name('proposals.public_view')->middleware('signed');

// PWA Manifest, Offline Fallback & Service Worker
Route::get('/manifest.json', function () {
    return response(file_get_contents(public_path('manifest.json')), 200, [
        'Content-Type' => 'application/manifest+json',
        'Cache-Control' => 'public, max-age=86400',
    ]);
});
Route::get('/offline.html', function () {
    return response(file_get_contents(public_path('offline.html')), 200, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'public, max-age=86400',
    ]);
});
Route::get('/sw.js', function () {
    return response(file_get_contents(public_path('sw.js')), 200, [
        'Content-Type' => 'application/javascript; charset=UTF-8',
        'Cache-Control' => 'no-cache',
    ]);
});

// Public Landing, Documentation & Legal Pages
Route::get('/', function () {
    if (auth()->check()) {
        $user = auth()->user();
        if (isset($user->organization) && $user->organization->status !== 'active') {
            return redirect()->route('auth.pending-approval');
        }

        return redirect()->to(\App\Support\NavigationConfig::getDashboardRouteForUser($user));
    }

    return view('pages.landing');
})->name('landing');
Route::get('/terms-and-conditions', [\App\Http\Controllers\PolicyPageController::class, 'show'])->defaults('slug', 'terms-and-conditions')->name('terms-and-conditions');
Route::get('/privacy-policy', [\App\Http\Controllers\PolicyPageController::class, 'show'])->defaults('slug', 'privacy-policy')->name('privacy-policy');
Route::get('/refund-and-cancellation-policy', [\App\Http\Controllers\PolicyPageController::class, 'show'])->defaults('slug', 'refund-and-cancellation-policy')->name('refund-and-cancellation-policy');

Route::get('/system-unlock', [\App\Http\Controllers\SystemUnlockController::class, 'show'])->name('system-unlock.show');
Route::post('/system-unlock', [\App\Http\Controllers\SystemUnlockController::class, 'unlock'])->middleware('throttle:10,1')->name('system-unlock.submit');

Route::get('/msg91-otp-test', [\App\Http\Controllers\Msg91OtpTestController::class, 'show'])->name('msg91-otp-test');
Route::post('/msg91-otp-test/verify', [\App\Http\Controllers\Msg91OtpTestController::class, 'verify'])->middleware('throttle:15,1')->name('msg91-otp-test.verify');
Route::view('/docs', 'pages.docs')->name('docs');
Route::view('/documentation', 'pages.docs');
Route::view('/developer/docs', 'pages.docs');

// Pending Approval Route
Route::view('pending-approval', 'pages.auth.pending-approval')->middleware(['auth'])->name('auth.pending-approval');

// Authenticated Core Dashboard
Route::get('dashboard', function () {
    $user = auth()->user();
    $role = \App\Support\NavigationConfig::getRoleKey($user);
    return view('pages.dashboard', ['role' => $role]);
})->middleware(['auth', 'verified'])->name('dashboard');

// Impersonation Stop Route
Route::get('/impersonate/stop', [ImpersonationController::class, 'stop'])->middleware(['auth'])->name('impersonate.stop');

// Lead Kanban Routes
Route::get('/notifications', \App\Livewire\Shared\NotificationCenter::class)->middleware('auth')->name('notifications.index');
Route::get('/notifications/{notification}/open', [\App\Http\Controllers\NotificationController::class, 'open'])->middleware('auth')->name('notifications.open');

Route::get('/leads', LeadKanban::class)->middleware(['auth'])->name('leads.index');

Route::get('/leads/kanban', LeadKanban::class)->middleware(['auth'])->name('leads.kanban');
Route::get('/leads/{lead}/whatsapp', function (\App\Models\Lead $lead) {
    $user = auth()->user();
    $isSuperAdmin = $user && ($user->hasAnyRole(['Super Admin', 'super-admin'])
        || \App\Support\NavigationConfig::getRoleKey($user) === 'super-admin');
    $allowed = $isSuperAdmin
        || \App\Models\Lead::panelQuery($user)->whereKey($lead->id)->exists();
    abort_unless($allowed, 403);

    $digits = preg_replace('/[^0-9]/', '', (string) $lead->mobile);
    abort_if(strlen($digits) < 5, 404);
    if (strlen($digits) === 10) {
        $digits = '91' . $digits;
    }

    return redirect()->away('https://wa.me/' . $digits);
})->middleware(['auth'])->whereNumber('lead')->name('leads.whatsapp');

Route::get('/leads/upload', BulkLeadUpload::class)->middleware(['auth'])->name('leads.upload');

Route::get('/leads/download-template', function () {
    return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\LeadImportTemplateExport(), 'Lead_Import_Template.xlsx');
})->middleware(['auth'])->name('leads.download-template');

Route::get('/leads/download-errors/{batch}', function (\App\Models\UploadBatch $batch) {
    $errors = $batch->error_log ?? [];
    $filename = "upload_errors_batch_{$batch->id}.csv";

    return response()->streamDownload(function () use ($errors) {
        $output = fopen('php://output', 'w');
        fputcsv($output, ['Row Number', 'Raw Data', 'Failure Reason']);

        foreach ($errors as $err) {
            fputcsv($output, [$err['row'] ?? '', $err['data'] ?? '', $err['reason'] ?? '']);
        }

        fclose($output);
    }, $filename, ['Content-Type' => 'text/csv']);
})->middleware(['auth'])->name('leads.download-errors');

Route::get('/leads/upload-batches/{batch}/download', \App\Http\Controllers\UploadBatchDownloadController::class)
    ->middleware(['auth'])
    ->name('leads.upload-batches.download');

Route::get('/leads/upload-history', UploadHistory::class)->middleware(['auth'])->name('leads.upload-history');

// Client Credit Wallet Route
Route::get('/credits', CreditWallet::class)->middleware(['auth'])->name('credits.wallet');

// Distribution Rules Route
Route::get('/projects/{project}/distribution', DistributionRuleForm::class)->middleware(['auth', 'role:Super Admin|super-admin'])->name('distribution.project');

// Dedicated Client Leads View (Redirect legacy link to Leads)
Route::get('/account-manager/leads', function () {
    return redirect()->route('leads.index');
})->middleware(['auth'])->name('account_manager.leads');

// Replacement Queue & Client History Routes
Route::get('/replacements', ReplacementQueue::class)->middleware(['auth', 'role:Super Admin|super-admin'])->name('replacements.queue');

Route::get('/client/replacements', ClientReplacementHistory::class)->middleware(['auth'])->name('replacements.client');

// Follow-ups Hub Route
Route::get('/followups', \App\Livewire\Activity\FollowupList::class)->middleware(['auth'])->name('followups.index');

// Reports Hub Route
Route::get('/reports', ReportsContainer::class)->middleware(['auth'])->name('reports.index');

// Settings Routes
Route::get('/settings/organization', OrganizationProfile::class)->middleware(['auth'])->name('settings.organization');
Route::get('/settings/lead-filters', LeadFilteringRules::class)->middleware(['auth'])->name('settings.lead-filters');
Route::get('/settings/integrations', IntegrationsManager::class)->middleware(['auth', 'role:Super Admin|super-admin'])->name('settings.integrations');

Route::get('/settings/users', UserInvite::class)->middleware(['auth'])->name('settings.users');

// Document Download Signed Route
Route::get('/documents/download/{path}', [DocumentDownloadController::class, 'download'])
    ->where('path', '.*')->middleware(['auth'])->name('documents.download');

// User Profile Route
Route::view('profile', 'profile')->middleware(['auth'])->name('profile');

// Role-based Route Groups (Spatie Laravel-Permission)
Route::middleware(['auth','role:Team Leader|team-leader'])->prefix('team-leader')->name('team-leader.')->group(function () {
    Route::view('/dashboard','pages.dashboard',['role'=>'team-leader'])->name('dashboard');
    Route::get('/team', BuilderTeamManager::class)->name('team');
});
Route::middleware(['auth', 'role:Super Admin|super-admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/archived-leads', \App\Livewire\Admin\ArchivedLeads::class)->name('archived-leads');
    Route::post('/leads/{id}/archive', [\App\Http\Controllers\Admin\LeadArchiveController::class, 'archive'])->whereNumber('id')->name('leads.archive');
    Route::post('/archived-leads/{id}/restore', [\App\Http\Controllers\Admin\LeadArchiveController::class, 'restore'])->whereNumber('id')->name('leads.restore');
    Route::delete('/archived-leads/{id}', [\App\Http\Controllers\Admin\LeadArchiveController::class, 'destroy'])->whereNumber('id')->name('leads.purge');
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/credits', AdminCredits::class)->name('credits');
    Route::get('/webhook-logs', WebhookLogs::class)->name('webhook-logs');
    Route::get('/audit-logs', AuditLogBrowser::class)->name('audit-logs');
    Route::get('/feedback', \App\Livewire\Admin\FeedbackReview::class)->name('feedback');
    Route::get('/lead-quality-feedback', \App\Livewire\Admin\LeadQualityReview::class)->name('lead-quality-feedback');
    Route::get('/feedback/{feedback}/attachment', \App\Http\Controllers\Admin\FeedbackAttachmentController::class)->name('feedback.attachment');
    Route::get('/failed-jobs', FailedJobsBrowser::class)->name('failed-jobs');
    Route::get('/recharge-requests', RechargeApprovalQueue::class)->name('recharge-requests');
    Route::get('/backups', BackupStatus::class)->name('backups');
    Route::get('/organizations', OrganizationManager::class)->name('organizations');
    Route::get('/organizations/{organization}', OrganizationDetail::class)->name('organizations.show');
    Route::get('/users', UserManager::class)->name('users');
    Route::get('/users/{user}/impersonate', [ImpersonationController::class, 'start'])->name('users.impersonate');
    Route::get('/notification-templates', NotificationTemplates::class)->name('notification-templates');
    Route::get('/policy-pages', [\App\Http\Controllers\Admin\AdminPolicyPageController::class, 'index'])->name('policy-pages.index');
    Route::put('/policy-pages/{policyPage}', [\App\Http\Controllers\Admin\AdminPolicyPageController::class, 'update'])->name('policy-pages.update');
    Route::get('/policy-pages/{policyPage}/preview', [\App\Http\Controllers\PolicyPageController::class, 'preview'])->name('policy-pages.preview');
    Route::get('/git-sync', GitSync::class)->name('git-sync');
    Route::get('/dev-tools', DevTools::class)->name('dev-tools');
    Route::get('/system-lock', \App\Livewire\Admin\SystemLockManager::class)->name('system-lock');
});

Route::middleware(['auth', 'role:Super Admin|super-admin|Builder/Developer|Builder|builder'])->prefix('builder')->name('builder.')->group(function () {
    Route::get('/dashboard', [BuilderDashboardController::class, 'index'])->name('dashboard');
    Route::get('/team', BuilderTeamManager::class)->name('team');
});

Route::middleware(['auth', 'role:Super Admin|super-admin|Broker|broker'])->prefix('broker')->name('broker.')->group(function () {
    Route::get('/dashboard', [BrokerDashboardController::class, 'index'])->name('dashboard');
});

Route::middleware(['auth', 'role:Super Admin|super-admin|Channel Partner|channel-partner'])->prefix('partner')->name('partner.')->group(function () {
    Route::get('/dashboard', [PartnerDashboardController::class, 'index'])->name('dashboard');
    Route::get('/team', PartnerTeamManager::class)->name('team');
});

Route::middleware(['auth', 'role:Super Admin|super-admin|Executive|Sales Executive|sales-executive'])->prefix('sales')->name('sales.')->group(function () {
    Route::get('/dashboard', [SalesDashboardController::class, 'index'])->name('dashboard');
});

Route::middleware(['auth', 'role:Super Admin|super-admin|Executive|Client|client'])->prefix('client')->name('client.')->group(function () {
    Route::get('/dashboard', [ClientDashboardController::class, 'index'])->name('dashboard');
    Route::get('/leads', AccountManagerLeads::class)->name('leads');
});

// Theme Customization Offcanvas Routes
Route::middleware(['auth'])->prefix('settings/theme')->name('settings.theme.')->group(function () {
    Route::post('/', [ThemeSettingsController::class, 'update'])->name('update');
    Route::post('/reset', [ThemeSettingsController::class, 'reset'])->name('reset');
});

Route::middleware(['auth', 'throttle:60,1'])->prefix('notifications/push')->name('notifications.push.')->group(function () {
    Route::get('/config', [\App\Http\Controllers\BrowserPushController::class, 'config'])->name('config');
    Route::post('/status', [\App\Http\Controllers\BrowserPushController::class, 'status'])->name('status');
    Route::post('/subscribe', [\App\Http\Controllers\BrowserPushController::class, 'store'])->middleware('throttle:browser-push-subscribe')->name('subscribe');
    Route::post('/unsubscribe', [\App\Http\Controllers\BrowserPushController::class, 'destroy'])->name('unsubscribe');
    Route::post('/test', [\App\Http\Controllers\BrowserPushController::class, 'test'])->middleware('throttle:browser-push-test')->name('test');
    Route::get('/message/{id}', [\App\Http\Controllers\BrowserPushController::class, 'message'])->name('message');
});

require __DIR__ . '/auth.php';

Route::get('/forms/{identifier}', [\App\Http\Controllers\CustomFormController::class, 'show'])->middleware('throttle:120,1')->name('custom-forms.public');
Route::middleware(['auth', 'role:Super Admin|super-admin'])->prefix('admin/custom-forms')->name('admin.custom-forms.')->group(function () {
    Route::get('/', \App\Livewire\Admin\CustomForms::class)->name('index');
    Route::get('/create', \App\Livewire\Admin\CustomFormEditor::class)->name('create');
    Route::get('/submissions', \App\Livewire\Admin\CustomFormSubmissions::class)->name('submissions');
    Route::get('/submissions/{submission}/attachment/{key}', [\App\Http\Controllers\CustomFormController::class, 'attachment'])->name('attachment');
    Route::get('/{form}/edit', \App\Livewire\Admin\CustomFormEditor::class)->name('edit');
    Route::get('/{form}/preview', [\App\Http\Controllers\CustomFormController::class, 'preview'])->name('preview');
});

Route::middleware(['auth', 'role:Super Admin|super-admin'])->group(function () {
    Route::get('/settings/integrations/zoho-books/{account}/connect', \App\Http\Controllers\Admin\ZohoBooksOAuthController::class.'@connect')->name('zoho-books.connect');
    Route::get('/settings/integrations/zoho-books/callback', \App\Http\Controllers\Admin\ZohoBooksOAuthController::class.'@callback')->name('zoho-books.callback');
});
