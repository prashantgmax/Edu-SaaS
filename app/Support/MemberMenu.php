<?php

namespace App\Support;

/**
 * The member dashboard items — exactly the fourteen of SRS §6, in its order.
 * Used by the dashboard and the side menu.
 */
final class MemberMenu
{
    /**
     * key (lang member.menu.*) => [route, icon, active route pattern]
     */
    public const ITEMS = [
        'profile' => ['member.profile.show', 'person', 'member.profile.show'],
        'edit_profile' => ['member.profile.edit', 'pencil-square', 'member.profile.edit'],
        'membership' => ['member.membership.show', 'award', 'member.membership.*'],
        'card' => ['member.card.show', 'person-vcard', 'member.card.*'],
        'renewal' => ['member.renewal.show', 'arrow-repeat', 'member.renewal.*'],
        'payments' => ['member.payments.index', 'credit-card', 'member.payments.*'],
        'receipts' => ['member.receipts.index', 'receipt', 'member.receipts.*'],
        'elections' => ['member.elections.index', 'calendar-event', 'member.elections.*'],
        'nominations' => ['member.nominations.index', 'file-earmark-person', 'member.nominations.*'],
        'voting' => ['member.voting.index', 'envelope-check', 'member.voting.*'],
        'results' => ['member.results.index', 'bar-chart', 'member.results.*'],
        'notifications' => ['member.notifications.index', 'bell', 'member.notifications.*'],
        'password' => ['member.password.edit', 'key', 'member.password.*'],
        'support' => ['member.support.index', 'life-preserver', 'member.support.*'],
    ];

    /**
     * @return list<array{key: string, route: string, icon: string, active: string, label: string}>
     */
    public static function items(): array
    {
        $items = [];
        foreach (self::ITEMS as $key => [$route, $icon, $active]) {
            $items[] = ['key' => $key, 'route' => $route, 'icon' => $icon, 'active' => $active, 'label' => __('member.menu.'.$key)];
        }

        return $items;
    }
}
