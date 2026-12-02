<?php
declare(strict_types=1);

namespace App\Http;

/** Codes de statut HTTP utilisés dans les réponses et leurs tests. */
final class HttpStatusCode
{
    public const HTTP_OK = 200;
    public const HTTP_FOUND = 302;
    public const HTTP_BAD_REQUEST = 400;
    public const HTTP_UNAUTHORIZED = 401;
    public const HTTP_FORBIDDEN = 403;
    public const HTTP_NOT_FOUND = 404;
    public const HTTP_CONFLICT = 409;
    public const HTTP_UNPROCESSABLE_ENTITY = 422;
    public const HTTP_INTERNAL_SERVER_ERROR = 500;
}
