<?php

/**
 * Biểu đồ cột ngày vẽ bằng SVG tự viết (không thư viện, không JavaScript).
 * Cột vuông, xanh nhạt, cột của ngày gần nhất tô đậm; số liệu đọc từ v_admin_daily_stats.
 *
 * @var array<int, array{date: string, count: int, gmv: string}> $series
 * @var string $valueLabel Nhãn đơn vị, vd "giao dịch hoàn thành"
 */
$series = is_array($series ?? null) ? $series : [];
$valueLabel = (string) ($valueLabel ?? 'giao dịch hoàn thành');

if ($series === []) {
    echo '<p class="text-muted text-small">Chưa có dữ liệu để vẽ biểu đồ.</p>';

    return;
}

$width = 720;
$height = 220;
$padLeft = 44;
$padRight = 8;
$padTop = 16;
$padBottom = 34;
$plotWidth = $width - $padLeft - $padRight;
$plotHeight = $height - $padTop - $padBottom;

$maxCount = 0;

foreach ($series as $point) {
    $maxCount = max($maxCount, (int) $point['count']);
}

// Làm tròn đỉnh trục lên bội số 5 để vạch lưới tròn số; biểu đồ không có dữ liệu thì lấy 5
$axisTop = max(5, (int) ceil($maxCount / 5) * 5);
$step = $plotWidth / count($series);
$barWidth = max(6, (int) floor($step * 0.55));
$gridLines = [];

for ($level = 1; $level <= 4; $level++) {
    $value = (int) round($axisTop * $level / 4);
    $gridLines[] = [
        'value' => $value,
        'y' => $padTop + $plotHeight - ($plotHeight * $level / 4),
    ];
}
?>
<figure class="chart-figure">
    <svg class="chart" viewBox="0 0 <?php echo $width; ?> <?php echo $height; ?>" role="img"
         aria-label="Biểu đồ <?php echo e($valueLabel); ?> theo ngày, cao nhất <?php echo $maxCount; ?>">
        <?php foreach ($gridLines as $line): ?>
            <line class="chart-grid" x1="<?php echo $padLeft; ?>" y1="<?php echo round($line['y'], 1); ?>"
                  x2="<?php echo $width - $padRight; ?>" y2="<?php echo round($line['y'], 1); ?>"></line>
            <text class="chart-label" x="<?php echo $padLeft - 8; ?>" y="<?php echo round($line['y'] + 3, 1); ?>"
                  text-anchor="end"><?php echo (int) $line['value']; ?></text>
        <?php endforeach; ?>

        <line class="chart-axis" x1="<?php echo $padLeft; ?>" y1="<?php echo $padTop + $plotHeight; ?>"
              x2="<?php echo $width - $padRight; ?>" y2="<?php echo $padTop + $plotHeight; ?>"></line>

        <?php foreach (array_values($series) as $index => $point): ?>
            <?php
            $count = (int) $point['count'];
            $barHeight = $count === 0 ? 0 : max(2, (int) round($plotHeight * $count / $axisTop));
            $x = (int) round($padLeft + $index * $step + ($step - $barWidth) / 2);
            $y = (int) round($padTop + $plotHeight - $barHeight);
            $isLast = $index === count($series) - 1;
            $date = (string) $point['date'];
            ?>
            <rect class="chart-col<?php echo $isLast ? ' is-last' : ''; ?>"
                  x="<?php echo $x; ?>" y="<?php echo $y; ?>"
                  width="<?php echo $barWidth; ?>" height="<?php echo $barHeight; ?>">
                <title><?php echo e(date('d/m/Y', strtotime($date)) . ': ' . $count . ' ' . $valueLabel); ?></title>
            </rect>

            <?php if ($count > 0): ?>
                <text class="chart-value" x="<?php echo $x + $barWidth / 2; ?>" y="<?php echo $y - 4; ?>"
                      text-anchor="middle"><?php echo $count; ?></text>
            <?php endif; ?>

            <?php if ($index % 2 === 0 || $isLast): ?>
                <text class="chart-label" x="<?php echo $x + $barWidth / 2; ?>"
                      y="<?php echo $padTop + $plotHeight + 16; ?>"
                      text-anchor="middle"><?php echo e(date('d/m', strtotime($date))); ?></text>
            <?php endif; ?>
        <?php endforeach; ?>
    </svg>

    <figcaption class="chart-legend">
        <span>Trục đứng: số <?php echo e($valueLabel); ?></span>
        <span>Đỉnh trục: <?php echo $axisTop; ?></span>
        <span>Cột đậm: <?php echo e(date('d/m/Y', strtotime((string) end($series)['date']))); ?></span>
    </figcaption>
</figure>
