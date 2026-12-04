<?php

namespace App\Exceptions;

use App\Http\Controllers\Admin\ApiTokenController;
use App\Models\Model as CatalogModel;
use App\Models\TruckAppliance;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Laravel\Sanctum\Exceptions\MissingAbilityException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        $this->renderable(function (AccessDeniedHttpException $e, Request $request) {
            $missing = $e->getPrevious();

            if ($request->is('api/*') && $missing instanceof MissingAbilityException && in_array(ApiTokenController::WRITE, $missing->abilities(), true)) {
                return response()->json([
                    'message' => __('This API token can only look things up. To make changes, create a token with “Allow changes” ticked on your Profile page.'),
                ], 403);
            }
        });

        $this->renderable(function (AuthorizationException $e, Request $request) {
            if ($request->routeIs('admin.*')) {
                abort(403, __('You do not have permission to access :module.', [
                    'module' => $this->routeModuleLabel($request),
                ]));
            }
        });

        $this->renderable(function (NotFoundHttpException $e, Request $request) {
            $missing = $e->getPrevious();

            if ($request->is('api/*') && $missing instanceof ModelNotFoundException) {
                return response()->json([
                    'message' => $this->apiNotFoundMessage($missing),
                ], 404);
            }
        });

        $this->reportable(function (Throwable $e) {
            //
        });
    }

    /**
     * Name the missing record in API terms (e.g. "item", not App\Models\TruckAppliance).
     */
    private function apiNotFoundMessage(ModelNotFoundException $e): string
    {
        $label = match ($e->getModel()) {
            TruckAppliance::class => 'item',
            CatalogModel::class => 'model',
            default => str(class_basename((string) $e->getModel()))->snake(' ')->toString(),
        };

        $ids = implode(', ', array_map('strval', (array) $e->getIds()));

        return $ids === '' ? "No {$label} found." : "No {$label} found with ID {$ids}.";
    }

    private function routeModuleLabel(Request $request): string
    {
        $routeName = (string) $request->route()?->getName();
        $module = str($routeName)
            ->after('admin.')
            ->before('.')
            ->replace(['_', '-'], ' ')
            ->title()
            ->toString();

        return match ($module) {
            '' => 'this module',
            'Dashboard' => 'Dashboard',
            default => $module,
        };
    }
}
