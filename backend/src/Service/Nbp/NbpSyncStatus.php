<?php

declare(strict_types=1);

namespace App\Service\Nbp;

/**
 * How a fill of a copy of NBP data ended.
 */
enum NbpSyncStatus: string
{
    /** The status as the API describes it (NbpGoldPriceSyncResource, NbpChfRateSyncResource). */
    public const string API_DESCRIPTION = 'How it ended: "updated" (new days were stored), "up_to_date" (the copy '
        .'already ended yesterday, or NBP had nothing newer) or "in_progress" (nothing was done: another request is '
        .'filling the copy at this moment).';

    /** The values of the status, for the OpenAPI schema. */
    public const array API_VALUES = ['updated', 'up_to_date', 'in_progress'];

    /** New days were fetched and stored. */
    case Updated = 'updated';

    /** The copy already ended yesterday, or NBP had nothing newer (a weekend, a holiday). */
    case UpToDate = 'up_to_date';

    /** Nothing was done: another request is filling the copy at this moment. */
    case InProgress = 'in_progress';
}
