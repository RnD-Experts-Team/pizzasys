<?php

namespace Database\Seeders\AuthRules;

/**
 * ScreensPizza: stations, their media, LiveKit tokens and usage recording per store,
 * plus the cross-store monitoring report.
 * The station list, station tokens (station password) and the station side of the secret
 * links are public, not here.
 */
class ScreensAuthRulesSeeder extends AuthRuleSeeder
{
    protected function service(): string
    {
        return 'Screens';
    }

    protected function rules(): array
    {
        return [
            ['POST', '/*/stations', 'scoped', ['screens user', 'screens manager']],
            ['POST', '/*/stations/**', 'scoped', ['screens user', 'screens manager']],
            ['DELETE', '/*/stations/**', 'scoped', ['screens user', 'screens manager']],
            ['GET', '/*/stations/*/media', 'scoped', ['screens user', 'screens manager']],
            ['POST', '/*/tokens/supervisor', 'scoped', ['screens user', 'screens manager']],
            ['POST', '/*/tokens/observer', 'scoped', ['screens manager']],
            // The drive-thru permission, through a role held AT the store: the Drive Thru itself,
            // and timed visits to the other stations (ScreenVisitController). ScreensPizza sends
            // a holder's /tokens/supervisor to a visit.
            ['POST', '/*/tokens/drive-thru', 'scoped', ['drive thru']],
            ['POST', '/*/tokens/visit', 'scoped', ['drive thru']],
            ['POST', '/*/tokens/visit/*/extend', 'scoped', ['drive thru']],
            // Station secret links (each station opens from a link bound to one device): seeing
            // their state, making or replacing one, freeing one for a new device. HQ only, so
            // unscoped: a store's own staff must never be able to mint a link for another device.
            // The station side (/station-link/join, /station-link/witness) is public, not here.
            ['GET', '/station-links', 'none', ['screens manager']],
            ['POST', '/station-links/*', 'none', ['screens manager']],
            ['POST', '/station-links/*/reset-device', 'none', ['screens manager']],
            // The Stations kit list (KioskController::stations): each station's kit version, last
            // heartbeat and Windows facts. HQ only, like the links. The kit's own release download and
            // heartbeat (/kiosk/release, /kiosk/release/installer, /kiosk/heartbeat) are public, not here.
            ['GET', '/kiosk/stations', 'none', ['screens manager']],
            // The media library across stores (MediaLibraryController): `screens media`, held through
            // a role AT the store, so a holder can see and send to their stores only. Every store must
            // pass (store_match_policy all).
            ['GET', '/media-library', 'scoped', ['screens media']],
            ['POST', '/media-library/uploads', 'scoped', ['screens media']],
            ['POST', '/media-library/uploads/*/chunks/*', 'scoped', ['screens media']],
            ['POST', '/media-library/uploads/*/complete', 'scoped', ['screens media']],
            ['POST', '/media-library/media/primary', 'scoped', ['screens media']],
            ['DELETE', '/media-library/media', 'scoped', ['screens media']],
            // Managers' browsers report their own Screen Project usage.
            ['POST', '/*/usage/segments', 'scoped', ['screens user', 'screens manager']],
            // Suspected playback on a manager's mic (a song, a recording): their browser reports the
            // flag with a short clip, under the same permission as its usage.
            ['POST', '/*/usage/playback', 'scoped', ['screens user', 'screens manager']],
            // Self-service: the signed-in person's own segments (the live "Today" view on the
            // Screens page). The endpoint filters on the token's user only, so any signed-in user.
            ['GET', '/usage/mine', 'none'],
            // The monitoring report, for screens managers (same as observer) at
            // EVERY store asked for.
            ['GET', '/usage/report', 'scoped', ['screens manager'], 'roles' => ['Department Viewer']],
            ['GET', '/usage/timeline', 'scoped', ['screens manager'], 'roles' => ['Department Viewer']],
            // The flags and their audio clips, in the monitoring report. HQ only, so unscoped: a clip
            // is a recording of a manager's microphone, and a store's own staff must not hear it.
            ['GET', '/usage/playback', 'none', ['screens manager']],
            ['GET', '/usage/playback/clip', 'none', ['screens manager']],
            // "Boots on the Ground" on the store dashboards (DSPR V1, Business Reports): their
            // permission, at EVERY store asked for, so a manager sees their store's managers.
            ['GET', '/usage/boots-on-the-ground', 'scoped', ['reports view', 'business reports'], 'roles' => ['Department Viewer']],
            // Report builder datasets (contract v1): the catalog is code, the query is the same
            // monitoring data as /usage/report, so the same role, at every store asked for.
            ['GET', '/report-datasets', 'none'],
            ['POST', '/report-datasets/screens.usage/query', 'scoped', ['screens manager'], 'allows_empty' => true, 'roles' => ['Department Viewer']],
        ];
    }

    protected function retired(): array
    {
        // The per-store raw listing was replaced by /usage/report and /usage/timeline (2026-10-14).
        return [
            ['GET', '/*/usage/segments'],
        ];
    }
}
