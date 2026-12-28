<?php

namespace Database\Seeders\AuthRules;

/**
 * ScreensPizza: stations, their media, LiveKit tokens and usage recording under /{storeId}/,
 * plus the cross-store monitoring report (stores[] in the query).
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
            // The drive-thru permission, held globally (given to the person, no role), so
            // unscoped: the Drive Thru itself, and timed visits to the other stations
            // (ScreenVisitController). ScreensPizza sends a holder's /tokens/supervisor to a visit.
            ['POST', '/*/tokens/drive-thru', 'none', ['drive thru']],
            ['POST', '/*/tokens/visit', 'none', ['drive thru']],
            ['POST', '/*/tokens/visit/*/extend', 'none', ['drive thru']],
            // Station secret links (each station opens from a link bound to one device): seeing
            // their state, making or replacing one, freeing one for a new device. HQ only, so
            // unscoped: a store's own staff must never be able to mint a link for another device.
            // The station side (/station-link/join, /station-link/witness) is public, not here.
            ['GET', '/station-links', 'none', ['screens manager']],
            ['POST', '/station-links/*', 'none', ['screens manager']],
            ['POST', '/station-links/*/reset-device', 'none', ['screens manager']],
            // The media library across stores (MediaLibraryController): `screens media`, held through
            // a role AT the store, so a holder can see and send to their stores only. Every store must
            // pass (store_match_policy all), and each endpoint reads the stores from ONE place only:
            // it acts on exactly those stores. A chunk names one of its upload's stores in ?store=.
            ['GET', '/media-library', 'scoped', ['screens media'], 'sources' => ['query' => ['stores']]],
            ['POST', '/media-library/uploads', 'scoped', ['screens media'], 'sources' => ['body' => ['stores']]],
            ['POST', '/media-library/uploads/*/chunks/*', 'scoped', ['screens media'], 'sources' => ['query' => ['store']]],
            ['POST', '/media-library/uploads/*/complete', 'scoped', ['screens media'], 'sources' => ['body' => ['stores']]],
            ['POST', '/media-library/media/primary', 'scoped', ['screens media'], 'sources' => ['body' => ['stores']]],
            ['DELETE', '/media-library/media', 'scoped', ['screens media'], 'sources' => ['body' => ['stores']]],
            // Managers' browsers report their own Screen Project usage.
            ['POST', '/*/usage/segments', 'scoped', ['screens user', 'screens manager']],
            // Suspected playback on a manager's mic (a song, a recording): their browser reports the
            // flag with a short clip, under the same permission as its usage.
            ['POST', '/*/usage/playback', 'scoped', ['screens user', 'screens manager']],
            // Self-service: the signed-in person's own segments (the live "Today" view on the
            // Screens page). The endpoint filters on the token's user only, so any signed-in user.
            ['GET', '/usage/mine', 'none'],
            // The monitoring report, for screens managers (same as observer) at
            // EVERY store in stores[]; the endpoints filter on stores[] only.
            ['GET', '/usage/report', 'scoped', ['screens manager'], 'sources' => ['query' => ['stores']], 'roles' => ['Department Viewer']],
            ['GET', '/usage/timeline', 'scoped', ['screens manager'], 'sources' => ['query' => ['stores']], 'roles' => ['Department Viewer']],
            // The flags and their audio clips, in the monitoring report. HQ only, so unscoped: a clip
            // is a recording of a manager's microphone, and a store's own staff must not hear it.
            ['GET', '/usage/playback', 'none', ['screens manager']],
            ['GET', '/usage/playback/clip', 'none', ['screens manager']],
            // "Boots on the Ground" on the store dashboards (DSPR V1, Business Reports): their
            // permission, at EVERY store in stores[], so a manager sees their store's managers.
            ['GET', '/usage/boots-on-the-ground', 'scoped', ['reports view', 'business reports'], 'sources' => ['query' => ['stores']], 'roles' => ['Department Viewer']],
            // Report builder datasets (contract v1): the catalog is code, the query is the same
            // monitoring data as /usage/report, so the same role, at every store in the body.
            ['GET', '/report-datasets', 'none'],
            ['POST', '/report-datasets/screens.usage/query', 'scoped', ['screens manager'], 'allows_empty' => true, 'sources' => ['body' => ['stores']], 'roles' => ['Department Viewer']],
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
