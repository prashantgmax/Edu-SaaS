<?php

namespace App\Services\Approvals;

use LogicException;

/**
 * Catalog (config/approvals.php) plus the handlers registered by the election
 * phases. Unknown or undecided actions can never be registered.
 */
final class ApprovalActions
{
    /** @var array<string, ApprovableAction|class-string<ApprovableAction>> */
    private array $handlers = [];

    public function register(ApprovableAction $action): void
    {
        $this->add($action->key(), $action);
    }

    /**
     * Registered by name and created when needed, so nothing of one request
     * is kept for the next.
     *
     * @param  class-string<ApprovableAction>  $class
     */
    public function registerClass(string $key, string $class): void
    {
        $this->add($key, $class);
    }

    /**
     * @param  ApprovableAction|class-string<ApprovableAction>  $action
     */
    private function add(string $key, ApprovableAction|string $action): void
    {
        if (! self::isKnown($key) || config("approvals.actions.{$key}.available") !== true) {
            throw new LogicException("Approval action [{$key}] is not in the catalog or not available.");
        }

        $this->handlers[$key] = $action;
    }

    public function has(string $key): bool
    {
        return isset($this->handlers[$key]);
    }

    public function get(string $key): ApprovableAction
    {
        $handler = $this->handlers[$key] ?? throw new LogicException("No handler is registered for approval action [{$key}].");
        $handler = is_string($handler) ? app($handler) : $handler;

        return $handler->key() === $key ? $handler : throw new LogicException("The handler of approval action [{$key}] has another key.");
    }

    public static function isKnown(string $key): bool
    {
        return array_key_exists($key, (array) config('approvals.actions', []));
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys((array) config('approvals.actions', []));
    }

    public static function permission(string $key): string
    {
        $permission = self::isKnown($key) ? config("approvals.actions.{$key}.permission") : null;

        return is_string($permission) && $permission !== '' ? $permission : throw new LogicException("Approval action [{$key}] has no permission.");
    }

    /**
     * Fail safe: needed unless the server configuration names the action.
     */
    public static function requiresSecondPerson(string $key): bool
    {
        return ! in_array($key, (array) config('approvals.switched_off', []), true);
    }
}
