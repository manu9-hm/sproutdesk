<?php
declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use SproutDesk\App;
use SproutDesk\Database;
use SproutDesk\Http\HttpError;
use SproutDesk\Http\Request;

try {
    $response = (new App(Database::connect()))->handle(Request::fromGlobals());
} catch (HttpError $error) {
    $response = App::failure($error);
} catch (PDOException $error) {
    error_log((string) $error);
    $response = App::failure(new HttpError(503, 'The database is not reachable. Try again in a minute.'));
}
$response->send();
