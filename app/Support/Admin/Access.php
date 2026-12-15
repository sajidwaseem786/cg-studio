<?php

namespace App\Support\Admin;

use App\Models\User;

/**
 * Admin Panel routes and least-privilege roles, as in reference/v1.40/CG_Studio_Admin_Panel_v1_40.html
 * (`groups` and `allowed`). Every admin role may open every page (operational metadata only); writing is
 * limited to the role's areas. Auditor is read-only. Studio users have no admin access at all.
 */
class Access
{
    public const ROLES = ['Super Admin', 'Model Operator', 'Finance', 'Moderator', 'Support', 'Wiki Editor', 'Auditor'];

    /** group => [page => [label, icon]] (prototype order). */
    public const GROUPS = [
        'OPERATIONS' => ['overview' => ['Overview', 'dashboard'], 'jobs' => ['Generation jobs', 'jobs'], 'worlds' => ['3D world sessions', 'world'], 'collaboration' => ['Collaboration & locks', 'users'], 'exports' => ['Resolve exports', 'download']],
        'AI & CREATIVE SYSTEM' => ['models' => ['Model catalogue', 'model'], 'capabilities' => ['Model capabilities', 'settings'], 'recommendations' => ['Recommendations', 'model'], 'prompts' => ['Prompt templates', 'book'], 'providers' => ['Provider connections', 'link']],
        'COMMERCIAL' => ['pricing' => ['Pricing & coins', 'money'], 'ledger' => ['Coin ledger & reconciliation', 'money'], 'plans' => ['Plan pricing & budgets', 'settings'], 'wallets' => ['Team wallet oversight', 'money'], 'reports' => ['Reports & analytics', 'chart']],
        'CONTENT & COMMUNITY' => ['projects' => ['Projects & assets', 'folder'], 'presets' => ['Presets & moderation', 'shield'], 'wiki' => ['Mini Wiki & localization', 'book'], 'visual-catalogue' => ['Visual Catalogue', 'eye']],
        'ACCOUNT & CONTROL' => ['users' => ['Users & workspaces', 'users'], 'support' => ['Support desk', 'jobs'], 'security' => ['Security & email passcodes', 'shield'], 'roles' => ['Roles & audit', 'shield'], 'system' => ['Platform settings', 'settings']],
    ];

    /** Write areas per role (prototype `allowed`). */
    public const WRITE = [
        'Super Admin' => ['*'],
        'Model Operator' => ['models', 'capabilities', 'recommendations', 'prompts', 'providers', 'jobs', 'worlds'],
        'Finance' => ['pricing', 'ledger', 'plans', 'wallets', 'reports'],
        'Moderator' => ['presets'],
        'Support' => ['support', 'jobs', 'exports', 'users'],
        'Wiki Editor' => ['wiki', 'visual-catalogue'],
        'Auditor' => [],
    ];

    public static function pages(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    public static function label(string $page): string
    {
        return self::pages()[$page][0] ?? $page;
    }

    public static function isAdmin(?User $u): bool
    {
        return $u && in_array($u->admin_role, self::ROLES, true) && ! $u->suspended_at;
    }

    public static function canWrite(?User $u, string $page): bool
    {
        if (! self::isAdmin($u)) {
            return false;
        }
        $areas = self::WRITE[$u->admin_role] ?? [];

        return in_array('*', $areas, true) || in_array($page, $areas, true);
    }
}
