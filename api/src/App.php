<?php
declare(strict_types=1);

namespace SproutDesk;

use PDOException;
use SproutDesk\Http\HttpError;
use SproutDesk\Http\Request;
use SproutDesk\Http\Response;
use SproutDesk\Http\Router;
use SproutDesk\Services\Admissions;
use SproutDesk\Services\Attendance;
use SproutDesk\Services\Audit;
use SproutDesk\Services\Auth;
use SproutDesk\Services\Billing;
use SproutDesk\Services\Children;
use SproutDesk\Services\Overview;
use Throwable;

/** Wires the services together and turns a Request into a Response. */
final class App
{
    // Duplicate key, deadlock, lock wait timeout: another request got there first.
    private const CONFLICTS = [1062, 1213, 1205];

    public readonly Auth $auth;
    public readonly Admissions $admissions;
    public readonly Children $children;
    public readonly Attendance $attendance;
    public readonly Billing $billing;
    public readonly Overview $overview;
    private readonly Router $router;

    public function __construct(public readonly Database $db, public readonly Clock $clock = new Clock())
    {
        $audit = new Audit($db, $clock);
        $this->auth = new Auth($db, $clock);
        $this->admissions = new Admissions($db, $clock, $audit);
        $this->children = new Children($db, $clock, $audit);
        $this->attendance = new Attendance($db, $clock, $audit, $this->children);
        $this->billing = new Billing($db, $clock, $audit);
        $this->overview = new Overview($db, $clock);

        $this->router = new Router();
        (require __DIR__ . '/routes.php')($this->router, $this);
    }

    public function handle(Request $request): Response
    {
        try {
            [$roles, $handler, $params] = $this->router->match($request->method, $request->path);
            if ($roles !== null) {
                $request->user = $this->auth->userFor($request->token);
                if (!in_array($request->user['role'], $roles, true)) {
                    throw new HttpError(403, 'Your account cannot do this.');
                }
            }

            return $handler($request, ...$params);
        } catch (HttpError $error) {
            return self::failure($error);
        } catch (PDOException $error) {
            if (in_array($error->errorInfo[1] ?? null, self::CONFLICTS, true)) {
                return self::failure(new HttpError(409, 'Someone else changed this at the same time. Try again.'));
            }

            return self::unexpected($error);
        } catch (Throwable $error) {
            return self::unexpected($error);
        }
    }

    public static function failure(HttpError $error): Response
    {
        return new Response(['error' => $error->getMessage(), 'fields' => (object) $error->fields], $error->status);
    }

    /** Details go to the server log, never to the client. */
    private static function unexpected(Throwable $error): Response
    {
        error_log((string) $error);

        return self::failure(new HttpError(500, 'Something went wrong on our side. Try again in a minute.'));
    }
}
