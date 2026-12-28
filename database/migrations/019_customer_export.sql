-- 20261224g: customer-list CSV export for every stamp-card plan.
-- Split out of advanced_stats (which stays GROWTH+ for cohorts/churn/
-- retention reports) into its own customer_export key: LITE/GROWTH/
-- PREMIUM = 1, REVIEWS = 0 (it collects no customer list). Code also
-- defaults a missing row from PlanService::FEATURE_MATRIX, so export
-- works before this runs; this makes the row visible/editable in admin
-- and listed on pricing from the database.
INSERT IGNORE INTO plan_features (plan_id, feature_key, feature_value, label)
  SELECT p.id, 'customer_export',
         CASE WHEN p.slug = 'reviews' THEN '0' ELSE '1' END,
         'Customer list CSV export'
  FROM plans p
  WHERE p.slug IN ('lite', 'growth', 'premium', 'reviews');
