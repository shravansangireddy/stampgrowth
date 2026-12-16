<?php
namespace App\Services;

/** ROI calculator math for the pricing page (pure, unit-tested). */
class RoiService
{
    /**
     * @param float $avgOrder      average order value ($)
     * @param int   $visitsMonth   customer visits per month
     * @param float $upliftPercent repeat-visit uplift from loyalty (e.g. 15 = +15%)
     * @param float $planCost      monthly plan cost ($)
     * @return array{extra_visits:float,extra_revenue:float,net_gain:float,roi_multiple:float,payback_visits:int}
     */
    public static function calculate(float $avgOrder, int $visitsMonth, float $upliftPercent, float $planCost): array
    {
        $avgOrder = max(0.0, $avgOrder);
        $visitsMonth = max(0, $visitsMonth);
        $upliftPercent = max(0.0, min(200.0, $upliftPercent));
        $planCost = max(0.0, $planCost);
        $extraVisits = $visitsMonth * $upliftPercent / 100.0;
        $extraRevenue = $extraVisits * $avgOrder;
        return [
            'extra_visits' => round($extraVisits, 1),
            'extra_revenue' => round($extraRevenue, 2),
            'net_gain' => round($extraRevenue - $planCost, 2),
            'roi_multiple' => $planCost > 0 ? round($extraRevenue / $planCost, 2) : 0.0,
            'payback_visits' => $avgOrder > 0 ? (int)ceil($planCost / $avgOrder) : 0,
        ];
    }
}
