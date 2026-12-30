<?php
/** Snapshot form alignment (build 20261227a): top-aligned grid, no stagger. */
echo "Snapshot form alignment (20261227a)\n";
$readJ = static fn(string $rel): string => file_get_contents(__DIR__ . '/../' . $rel);
$nfc = $readJ('app/Views/dashboard/review_nfc.php');
check('snapshot form: top-aligned grid, no align-items-end stagger',
    str_contains($nfc, 'action="/dashboard/review-nfc/snapshots" class="row g-3 align-items-start')
    && !str_contains($nfc, 'align-items-end'));
check('snapshot form: labels for/id preserved for all four fields',
    str_contains($nfc, 'for="snap-location"') && str_contains($nfc, 'id="snap-location" name="location_id"')
    && str_contains($nfc, 'for="snap-rating"') && str_contains($nfc, 'id="snap-rating" name="rating"')
    && str_contains($nfc, 'for="snap-count"') && str_contains($nfc, 'id="snap-count" name="review_count"')
    && str_contains($nfc, 'for="snap-date"') && str_contains($nfc, 'id="snap-date" name="captured_on"'));
check('snapshot form: helper text tied to its field via aria-describedby',
    str_contains($nfc, 'aria-describedby="snap-rating-help"') && str_contains($nfc, 'id="snap-rating-help"')
    && str_contains($nfc, 'aria-describedby="snap-date-help"') && str_contains($nfc, 'id="snap-date-help"'));
check('snapshot form: button column has label-height spacer, stacks on mobile',
    str_contains($nfc, 'col-12 col-md-4') && str_contains($nfc, 'invisible" aria-hidden="true">Save</span>')
    && str_contains($nfc, '<button class="btn btn-primary w-100">Save snapshot</button>'));
$mon = $readJ('app/Views/dashboard/review_monitoring.php');
check('monitoring map form: same top-aligned pattern, no stagger',
    str_contains($mon, 'action="/dashboard/review-monitoring/map" class="row g-3 align-items-start')
    && !str_contains($mon, 'align-items-end'));
check('build bumped to 20261230a',
    str_contains($readJ('public/version.json'), '20261230a')
    && str_contains($readJ('app/Views/layouts/app.php'), '?v=20261230a'));
