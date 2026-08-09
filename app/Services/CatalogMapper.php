<?php

namespace App\Services;

use App\Models\CanonicalService;
use App\Models\Service;

/**
 * Groups per-provider `services` rows into canonical services by a normalized
 * name key (CanonicalService::slugFor), so "WhatsApp" from four providers
 * becomes one canonical item. Shared by the `catalog:map` command and the
 * admin "Auto-map" button so the two can never diverge.
 *
 * Mapping is a curation aid, not an authority: a wrong grouping (two providers
 * that name different services identically, say) is fixable by hand on the
 * service edit page, which is why the default pass NEVER overwrites an
 * existing link. Only --relink re-maps already-linked rows.
 */
class CatalogMapper
{
    /**
     * @return array{canonicals_created: int, services_linked: int}
     */
    public function mapAll(bool $relink = false): array
    {
        $created = 0;
        $linked = 0;

        // Cache canonical rows by slug so a 3,000-row catalogue makes one
        // find-or-create per distinct service name, not per row.
        $canonicalCache = [];

        // chunkById is safe even though we write canonical_service_id inside the
        // loop: it paginates by id > lastId ascending, and rows we've already
        // updated sit below the cursor, so the whereNull filter shifting under
        // us can never skip an unseen row. (--relink drops that filter entirely.)
        Service::query()
            ->when(! $relink, fn ($q) => $q->whereNull('canonical_service_id'))
            ->orderBy('id')
            ->chunkById(500, function ($services) use (&$created, &$linked, &$canonicalCache, $relink) {
                foreach ($services as $service) {
                    $name = trim((string) $service->name);
                    if ($name === '') {
                        continue;
                    }

                    $slug = CanonicalService::slugFor($name);
                    if ($slug === '') {
                        continue;
                    }

                    if (! isset($canonicalCache[$slug])) {
                        $canonical = CanonicalService::firstOrCreate(
                            ['slug' => $slug],
                            ['name' => $name, 'category' => $service->category, 'is_active' => true],
                        );

                        if ($canonical->wasRecentlyCreated) {
                            $created++;
                        }

                        $canonicalCache[$slug] = $canonical;
                    }

                    $canonical = $canonicalCache[$slug];

                    if (($relink || $service->canonical_service_id === null)
                        && $service->canonical_service_id !== $canonical->id) {
                        $service->canonical_service_id = $canonical->id;
                        $service->save();
                        $linked++;
                    }
                }
            });

        return ['canonicals_created' => $created, 'services_linked' => $linked];
    }
}
