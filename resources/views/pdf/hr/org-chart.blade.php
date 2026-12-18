<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>الهيكل التنظيمي — الدرجات الوظيفية والصلاحيات</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 10mm;
        }
        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Arial, sans-serif;
            margin: 0;
            padding: 0;
            background: #ffffff;
            color: #0f172a;
            direction: rtl;
        }
        .header-bar {
            border-bottom: 2px solid #059669;
            padding-bottom: 10px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }
        .header-accent {
            height: 5px;
            background: linear-gradient(to left, #059669, #10b981, #4f46e5);
            border-radius: 999px;
            margin-bottom: 10px;
        }
        .title-block h1 {
            margin: 0;
            font-size: 18px;
            font-weight: 800;
            color: #0f172a;
        }
        .title-block p {
            margin: 3px 0 0;
            font-size: 11px;
            color: #64748b;
            font-weight: 600;
        }
        .legend {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-top: 8px;
            font-size: 10px;
            font-weight: 700;
            color: #475569;
        }
        .legend-item {
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .legend-dot {
            width: 10px;
            height: 10px;
            border-radius: 3px;
            display: inline-block;
        }
        .stats-row {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .stat-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 6px 12px;
            text-align: center;
        }
        .stat-label {
            font-size: 9px;
            color: #64748b;
            font-weight: 700;
        }
        .stat-val {
            font-size: 13px;
            font-weight: 800;
            color: #0f172a;
            margin-top: 2px;
        }

        /* Org Tree */
        .tree-wrapper {
            width: 100%;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            overflow: visible;
        }
        .tree-content {
            display: inline-flex;
            justify-content: center;
            gap: 24px;
            padding: 10px 8px;
        }
        .node-col {
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .node-card {
            min-width: 118px;
            max-width: 150px;
            padding: 8px 10px;
            border-radius: 12px;
            border: 1.5px solid #cbd5e1;
            text-align: center;
            break-inside: avoid;
        }
        .node-exec {
            background: linear-gradient(135deg, #059669, #047857);
            border-color: #10b981;
            color: #ffffff;
        }
        .node-sup {
            background: linear-gradient(135deg, #ecfdf5, #d1fae5);
            border-color: #6ee7b7;
            color: #065f46;
        }
        .node-op {
            background: linear-gradient(135deg, #ffffff, #f8fafc);
            border-color: #cbd5e1;
            color: #1e293b;
        }
        .node-name {
            font-size: 11px;
            font-weight: 800;
            line-height: 1.35;
            margin-bottom: 5px;
        }
        .node-badges {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 4px;
        }
        .badge {
            font-size: 8.5px;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 6px;
            background: rgba(0, 0, 0, 0.06);
            border: 1px solid rgba(0, 0, 0, 0.08);
        }
        .node-exec .badge {
            background: rgba(255, 255, 255, 0.18);
            border-color: rgba(255, 255, 255, 0.25);
            color: #ffffff;
        }

        .children-wrap {
            position: relative;
            display: flex;
            justify-content: center;
            margin-top: 22px;
        }
        .v-line-parent {
            position: absolute;
            top: -22px;
            left: 50%;
            transform: translateX(-50%);
            width: 2px;
            height: 22px;
            background: #94a3b8;
        }
        .children-row {
            display: flex;
            justify-content: center;
        }
        .child-slot {
            position: relative;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 0 8px;
        }
        .h-line {
            position: absolute;
            top: 0;
            height: 2px;
            background: #94a3b8;
        }
        .h-first { left: 0; width: 50%; }
        .h-last { right: 0; width: 50%; }
        .h-mid { left: 0; right: 0; width: 100%; }
        .v-line-child {
            width: 2px;
            height: 22px;
            background: #94a3b8;
        }

        .footer-bar {
            margin-top: 14px;
            padding-top: 8px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            font-size: 9.5px;
            font-weight: 700;
            color: #64748b;
        }
    </style>
</head>
<body>
    <div class="header-accent"></div>

    <div class="header-bar">
        <div class="title-block">
            <h1>الهيكل التنظيمي العام — الدرجات الوظيفية والصلاحيات</h1>
            <p>التسلسل الهرمي والمسميات الوظيفية للمدرسة</p>
            <div class="legend">
                <span class="legend-item">
                    <span class="legend-dot" style="background:#059669;"></span>
                    الإدارة العليا / القيادي (1–4)
                </span>
                <span class="legend-item">
                    <span class="legend-dot" style="background:#d1fae5; border:1px solid #6ee7b7;"></span>
                    الإدارة الإشرافية (5–9)
                </span>
                <span class="legend-item">
                    <span class="legend-dot" style="background:#ffffff; border:1px solid #cbd5e1;"></span>
                    الكادر التشغيلي (10+)
                </span>
            </div>
        </div>

        <div class="stats-row">
            <div class="stat-box">
                <div class="stat-label">الدرجات الوظيفية</div>
                <div class="stat-val">{{ $stats['total_grades'] ?? 0 }}</div>
            </div>
            <div class="stat-box">
                <div class="stat-label">الموظفون</div>
                <div class="stat-val">{{ $stats['total_employees'] ?? 0 }}</div>
            </div>
            <div class="stat-box">
                <div class="stat-label">تاريخ التصدير</div>
                <div class="stat-val" style="font-size:11px;">{{ now()->format('Y-m-d') }}</div>
            </div>
        </div>
    </div>

    @php
        $renderTree = function (array $node) use (&$renderTree) {
            $level = (int) ($node['level'] ?? 10);
            $cls = $level <= 4 ? 'node-exec' : ($level <= 9 ? 'node-sup' : 'node-op');
            $children = $node['children'] ?? [];
            $count = count($children);

            echo '<div class="node-col">';
            echo '<div class="node-card ' . $cls . '">';
            echo '<div class="node-name">' . e($node['name']) . '</div>';
            echo '<div class="node-badges">';
            echo '<span class="badge">مستوى ' . $level . '</span>';
            echo '<span class="badge">' . (int) ($node['employees_count'] ?? 0) . ' موظف</span>';
            echo '</div>';
            echo '</div>';

            if ($count > 0) {
                echo '<div class="children-wrap">';
                echo '<div class="v-line-parent"></div>';
                echo '<div class="children-row">';
                foreach ($children as $idx => $child) {
                    echo '<div class="child-slot">';
                    if ($count > 1) {
                        $hCls = $idx === 0 ? 'h-first' : ($idx === $count - 1 ? 'h-last' : 'h-mid');
                        echo '<div class="h-line ' . $hCls . '"></div>';
                    }
                    echo '<div class="v-line-child"></div>';
                    $renderTree($child);
                    echo '</div>';
                }
                echo '</div>';
                echo '</div>';
            }

            echo '</div>';
        };
    @endphp

    <div class="tree-wrapper" id="org-tree-zoom">
        <div class="tree-content" id="org-tree-content">
            @forelse($roots as $root)
                {!! $renderTree($root) !!}
            @empty
                <div style="padding:40px; color:#94a3b8; font-weight:700;">لا توجد درجات وظيفية لعرضها</div>
            @endforelse
        </div>
    </div>

    <div class="footer-bar">
        <span>وثيقة رسمية — الهيكل التنظيمي للدرجات الوظيفية والصلاحيات</span>
        <span>اعتماد الإدارة / الموارد البشرية: ........................................</span>
    </div>

    <script>
        (function () {
            var content = document.getElementById('org-tree-content');
            var zoomWrap = document.getElementById('org-tree-zoom');
            if (!content || !zoomWrap) return;
            var maxW = 1020;
            var maxH = 540;
            var cw = content.scrollWidth || maxW;
            var ch = content.scrollHeight || maxH;
            var scale = Math.min(1, maxW / cw, maxH / ch);
            if (scale < 1) {
                zoomWrap.style.zoom = Math.max(0.2, scale).toFixed(3);
            }
        })();
    </script>
</body>
</html>
