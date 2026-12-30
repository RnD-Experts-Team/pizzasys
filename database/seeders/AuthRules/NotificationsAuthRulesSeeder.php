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
            // Composer pickers for a "by role" post: roles and stores, with counts.
            ['GET', '/announcements/audience/roles', 'none', ['manage announcements']],
            ['GET', '/announcements/audience/stores', 'none', ['manage announcements']],
            // Files (PDF/Word/Excel) attached to a post: only writers add them.
            ['POST', '/announcements/media/document', 'none', ['manage announcements']],
            // A post's video (chunked upload): only writers; comments never carry video.
            ['POST', '/announcements/media/video/uploads', 'none', ['manage announcements']],
            ['POST', '/announcements/media/video/uploads/*/chunks/*', 'none', ['manage announcements']],
            ['DELETE', '/announcements/media/video/uploads/*', 'none', ['manage announcements']],
            // Reports: the overview and one post's CSV (who saw, voted, answered).
            ['GET', '/announcements/reports/overview', 'none', ['manage announcements']],
            ['GET', '/announcements/reports/*', 'none', ['manage announcements']],

            // ── Announcements: the caller's own feed ─────────────────────────
            // GET /announcements/* (admin show) also matches these two paths, so
            // they sit at priority 0 to be checked first.
            ['GET', '/announcements/visible', 'none', [], 'priority' => 0],
            ['GET', '/announcements/unseen', 'none', [], 'priority' => 0],
            ['POST', '/announcements/mark-seen', 'none'],

            // ── Announcements: reacting (any signed-in user) ─────────────────
            // NotificationsPizza itself only lets in people the post is for (404).
            ['POST', '/announcements/*/like', 'none'],
            // A post has many polls and questions, each by its id.
            ['PUT', '/announcements/*/polls/*/vote', 'none'],
            ['DELETE', '/announcements/*/polls/*/vote', 'none'],
            // Refused there unless the poll shows voters to this user.
            ['GET', '/announcements/*/polls/*/voters', 'none'],
            ['PUT', '/announcements/*/questions/*/answer', 'none'],
            // The others' answers: refused there unless the question shares them with this user.
            ['GET', '/announcements/*/questions/*/answers', 'none'],
            ['POST', '/announcements/snooze', 'none'], // one post or the whole popup (announcement_ids)

            // ── Announcements: comments (any signed-in user) ─────────────────
            ['GET', '/announcements/*/comments', 'none'],
            ['POST', '/announcements/*/comments', 'none'],
            // Your own comment only (NotificationsPizza checks); others' is the admin route below.
            ['DELETE', '/announcements/announcement/comments/*', 'none'],
            ['POST', '/announcements/announcement/comments/*/like', 'none'],
            // The comment composer: @mention search, a photo, GIFs.
            ['GET', '/announcements/mentions/users', 'none'],
            ['POST', '/announcements/media/image', 'none'],
            ['GET', '/announcements/media/gifs/search', 'none'],
            ['GET', '/announcements/media/gifs/trending', 'none'],

            // ── Announcements: replies and comment moderation ───────────────
            // Any signed-in user reads a comment's replies.
            ['GET', '/announcements/announcement/comments/*/replies', 'none'],
            // Deleting someone else's comment: no role holds the permission, so super admin only.
            // NotificationsPizza refuses this route when no rule matches, so it must stay listed.
            ['DELETE', '/announcements/admin/comments/*', 'none', ['moderate comments']],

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

    protected function retired(): array
    {
        return [
            // One poll / question per post: replaced by /polls/{poll}/... and /questions/{question}/...
            ['PUT', '/announcements/*/poll/vote'],
            ['DELETE', '/announcements/*/poll/vote'],
            ['GET', '/announcements/*/poll/voters'],
            ['PUT', '/announcements/*/question/answer'],
        ];
    }
}
