<?php

namespace App\Http\Middleware;

use App\Models\CustomForm;
use App\Support\CustomFormSchema;
use Closure;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Middleware\HandleCors;

/** Narrow, credential-free CORS for public custom-form submissions only. */
class CustomFormCors extends HandleCors
{
    public function handle($request, Closure $next)
    {
        if (! $request->is('api/custom-forms/*/submissions')) {
            return parent::handle($request, $next);
        }
        $origin = $request->header('Origin');
        $form = CustomForm::where('uuid', $request->segment(3))->where('status', 'published')->whereNotNull('published_schema')->firstOrFail();
        $allowed = $form->published_schema['settings']['allowed_domains'] ?? [];
        abort_if($origin && $origin !== $request->getSchemeAndHttpHost() && $allowed && ! in_array($origin, $allowed, true), 403);
        try {
            $response = $request->isMethod('OPTIONS') ? response('', 204) : $next($request);
        } catch (\Throwable $e) {
            $response = app(ExceptionHandler::class)->render($request, $e);
        }
        if ($origin && CustomFormSchema::origin($origin)) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Access-Control-Allow-Methods', 'POST, OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Accept');
            $response->headers->set('Access-Control-Max-Age', '600');
            $response->headers->set('Vary', 'Origin', false);
        }

        return $response;
    }
}
