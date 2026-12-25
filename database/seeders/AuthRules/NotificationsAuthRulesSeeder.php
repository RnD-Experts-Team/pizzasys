<?php

namespace Database\Seeders\AuthRules;

/**
 * NotificationsPizza: announcements and the signed-in user's own notifications.
 * Announcements carry no store, so the admin routes are global checks.
 */
class NotificationsAuthRulesSeeder extends AuthRuleSeeder
{
    protected function service(): string
    {
        return 'Notifications';
    }

    protected function rules(): array
    {
        return [
            // ── Announcements: admin ─────────────────────────────────────────
            // Unified calendar feed: announcements are for everyone, like the visible feed.
            ['GET', '/announcements/calendar/feed', 'none'],
            ['GET', '/announcements', 'none', ['manage announcements']],
            ['POST', '/announcements', 'none', ['manage announcements']],
            ['GET', '/announcements/*', 'none', ['manage announcements']],
            ['PUT', '/announcements/*', 'none', ['manage announcements']],
            ['DELETE', '/announcements/*', 'none', ['manage announcements']],
            // Names of the people a "specific users" post is for (the composer, when editing).
            ['GET', '/announcements/*/recipients', 'none', ['manage announcements']],
            // Files (PDF/Word/Excel) attached to a post: only writers add them.
            ['POST', '/announcements/media/document', 'none', ['manage announcements']],

            // ── Announcements: the caller's own feed ─────────────────────────
            // GET /announcements/* (admin show) also matches these two paths, so
            // they sit at priority 0 to be checked first.
            ['GET', '/announcements/visible', 'none', [], 'priority' => 0],
            ['GET', '/announcements/unseen', 'none', [], 'priority' => 0],
            ['POST', '/announcements/mark-seen', 'none'],

            // ── Announcements: replies and comment moderation ───────────────
            // Any signed-in user reads a comment's replies.
            ['GET', '/announcements/announcement/comments/*/replies', 'none'],
            // Deleting someone else's comment: super admin only. NotificationsPizza
            // refuses this route when no rule matches, so it must stay listed.
            ['DELETE', '/announcements/admin/comments/*', 'none', [], 'roles' => ['super-admin']],

            // ── Notifications: filtered to the caller ────────────────────────
            ['GET', '/notifications', 'none'],
            ['GET', '/notifications/unread', 'none'],
            ['POST', '/notifications/read-all', 'none'],
            ['POST', '/notifications/*/read', 'none'],
            // Browser push: any signed-in user turns it on/off for their own browser.
            ['POST', '/notifications/push-tokens', 'none'],
            ['DELETE', '/notifications/push-tokens', 'none'],
            ['GET', '/broadcasting/auth', 'none'],
            ['POST', '/broadcasting/auth', 'none'],
        ];
    }
}
