<?php

namespace App\Services\Kpi;

/**
 * يحوّل config/kpi.php إلى هيكل جاهز لـ Inertia (عناوين عربية وقيم مستقرة).
 */
class KpiUiService
{
    /**
     * @param  array<int, array{value: string, label: string}>  $rows
     * @return array<int, array{title: string, value: string}>
     */
    public static function toTitleValueOptions(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = ['title' => $row['label'], 'value' => $row['value']];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public static function formPayload(): array
    {
        $c = config('kpi', []);

        $ruleTypes = is_array($c['rule_types'] ?? null) ? $c['rule_types'] : [];
        $projectScoped = [];
        foreach ($ruleTypes as $row) {
            if (! empty($row['project_scoped'])) {
                $projectScoped[] = $row['value'];
            }
        }

        return [
            'calculationTypeOptions' => self::toTitleValueOptions($c['calculation_types'] ?? []),
            'calculationRuleOptions' => self::toTitleValueOptions($ruleTypes),
            'performanceDirectionOptions' => self::toTitleValueOptions($c['performance_directions'] ?? []),
            'hrMetricOptions' => self::toTitleValueOptions($c['hr_metrics'] ?? []),
            'unitOptions' => self::toTitleValueOptions($c['units'] ?? []),
            'periodTypeOptions' => self::toTitleValueOptions($c['period_types'] ?? []),
            'taskStatusOptions' => self::toTitleValueOptions($c['task_statuses'] ?? []),
            'projectScopedRuleTypes' => $projectScoped,
            'defaultCalculationRule' => $c['default_calculation_rule'] ?? [],
            'defaults' => $c['defaults'] ?? ['target_value' => 90, 'unit' => 'percentage'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function ruleTypeLabelsMap(): array
    {
        $c = config('kpi', []);
        $ruleTypes = is_array($c['rule_types'] ?? null) ? $c['rule_types'] : [];
        $map = [];
        foreach ($ruleTypes as $row) {
            $map[$row['value']] = $row['label'];
        }

        return $map;
    }

    /**
     * @return array<string, mixed>
     */
    public static function indexPayload(): array
    {
        $c = config('kpi', []);
        $idx = is_array($c['index'] ?? null) ? $c['index'] : [];
        $perf = is_array($c['performance_status'] ?? null) ? $c['performance_status'] : [];
        $order = $idx['chart_pie_label_order'] ?? ['on_track', 'at_risk', 'off_track'];
        $pieLabels = [];
        foreach ($order as $key) {
            if (isset($perf[$key]['label'])) {
                $pieLabels[] = $perf[$key]['label'];
            }
        }

        $calcTypes = $c['calculation_types'] ?? [];
        $calculationTypeFilterOptions = array_merge(
            [['title' => 'الكل', 'value' => '']],
            self::toTitleValueOptions($calcTypes)
        );

        return [
            'tableHeaders' => $idx['table_headers'] ?? [],
            'chartPieLabels' => $pieLabels,
            'activitySeriesName' => $idx['activity_series_name'] ?? 'عدد القياسات',
            'calculationTypeFilterOptions' => $calculationTypeFilterOptions,
            'isActiveFilterOptions' => self::toTitleValueOptions($idx['is_active_filter_options'] ?? []),
            'performanceStatus' => $perf,
            'calculationTypePresentation' => self::calculationTypePresentation($calcTypes),
        ];
    }

    /**
     * @param  array<int, array{value: string, label: string}>  $calcTypes
     * @return array<string, array{label: string, color: string}>
     */
    protected static function calculationTypePresentation(array $calcTypes): array
    {
        $map = [];
        foreach ($calcTypes as $row) {
            $color = $row['value'] === 'dynamic' ? 'success' : 'info';
            $map[$row['value']] = ['label' => $row['label'], 'color' => $color];
        }

        return $map;
    }

    /**
     * @return array<string, mixed>
     */
    public static function reportPayload(): array
    {
        $c = config('kpi', []);
        $rep = is_array($c['report'] ?? null) ? $c['report'] : [];
        $perf = is_array($c['performance_status'] ?? null) ? $c['performance_status'] : [];
        $idx = is_array($c['index'] ?? null) ? $c['index'] : [];
        $order = $idx['chart_pie_label_order'] ?? ['on_track', 'at_risk', 'off_track'];
        $pieLabels = [];
        foreach ($order as $key) {
            if (isset($perf[$key]['label'])) {
                $pieLabels[] = $perf[$key]['label'];
            }
        }

        return [
            'seriesTarget' => $rep['series_target'] ?? 'المستهدف',
            'seriesActual' => $rep['series_actual'] ?? 'الفعلي',
            'seriesMeasured' => $rep['series_measured'] ?? 'القيمة المقاسة',
            'yAxisValuePrefix' => $rep['y_axis_value_prefix'] ?? 'القيمة',
            'chartPieLabels' => $pieLabels,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function showPayload(): array
    {
        $c = config('kpi', []);

        return [
            'ruleTypeLabels' => self::ruleTypeLabelsMap(),
            'performanceStatus' => $c['performance_status'] ?? [],
        ];
    }

    /**
     * قيم التحقق من الطلبات (تطابق تعريفات config).
     *
     * @return array{rule_types: list<string>, calculation_types: list<string>, performance_directions: list<string>, hr_metrics: list<string>, units: list<string>, period_types: list<string>, task_status_values: list<string>}
     */
    public static function validationLists(): array
    {
        $c = config('kpi', []);

        return [
            'rule_types' => array_values(array_filter(array_map(
                fn ($r) => is_array($r) && isset($r['value']) ? (string) $r['value'] : null,
                $c['rule_types'] ?? []
            ))),
            'calculation_types' => array_values(array_filter(array_map(
                fn ($r) => is_array($r) && isset($r['value']) ? (string) $r['value'] : null,
                $c['calculation_types'] ?? []
            ))),
            'performance_directions' => array_values(array_filter(array_map(
                fn ($r) => is_array($r) && isset($r['value']) ? (string) $r['value'] : null,
                $c['performance_directions'] ?? []
            ))),
            'hr_metrics' => array_values(array_filter(array_map(
                fn ($r) => is_array($r) && isset($r['value']) ? (string) $r['value'] : null,
                $c['hr_metrics'] ?? []
            ))),
            'units' => array_values(array_filter(array_map(
                fn ($r) => is_array($r) && isset($r['value']) ? (string) $r['value'] : null,
                $c['units'] ?? []
            ))),
            'period_types' => array_values(array_filter(array_map(
                fn ($r) => is_array($r) && isset($r['value']) ? (string) $r['value'] : null,
                $c['period_types'] ?? []
            ))),
            'task_status_values' => array_values(array_filter(array_map(
                fn ($r) => is_array($r) && isset($r['value']) ? (string) $r['value'] : null,
                $c['task_statuses'] ?? []
            ))),
        ];
    }
}
