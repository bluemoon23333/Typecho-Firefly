<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

use FireflyTheme\AppearancePreset;

$groups = AppearancePreset::groups($saved);
?>
<details class="typecho-option" data-ff-appearance-preset>
    <summary>预览 Firefly 外观与媒体预设</summary>
    <p>可勾选「本地歌单」试听并添加示例曲。选好后可直接应用，也可用页底「保存设置」。其他编辑请单独保存。</p>
    <table class="typecho-list-table">
        <thead><tr><th scope="col">项目</th><th scope="col">当前</th><th scope="col">应用后</th></tr></thead>
        <tbody>
        <?php foreach ($groups as $id=>$item): ?>
        <tr data-preset="<?= ff_e($id) ?>">
            <th scope="row">
                <?php if ($item['changes']): ?>
                <label><input type="checkbox" name="<?= ff_e(AppearancePreset::CHOICES[$id]) ?>" value="1"> <?= ff_e($item['label']) ?></label>
                <?php else: ?><?= ff_e($item['label']) ?><?php endif; ?>
            </th>
            <td><?= ff_e($item['current']) ?></td>
            <td>
                <?php if ($item['changes']): ?>
                <?= ff_e($item['proposed']) ?>
                <?php if ($id==='wallpaper'): ?>
                <div><img src="<?= ff_e(ff_asset('meadow.webp')) ?>" width="104" alt="桌面示例壁纸">
                <img src="<?= ff_e(ff_asset(AppearancePreset::MOBILE_ART)) ?>" width="55" alt="手机示例壁纸"></div>
                <?php elseif ($id==='music'): ?>
                <div><audio controls preload="none" style="width:13rem;max-width:100%" src="<?= ff_e(ff_asset(AppearancePreset::SAMPLE_AUDIO)) ?>" aria-label="试听示例曲"></audio></div>
                <?php endif; ?>
                <?php else: ?>保留当前设置<?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if (array_filter(array_column($groups,'changes'))): ?>
    <input type="submit" class="btn primary ff-apply-preview" value="应用所选预设">
    <input type="hidden" name="<?= AppearancePreset::SUBMIT ?>" value="<?= ff_e(AppearancePreset::fingerprint($saved)) ?>">
    <?php endif; ?>
</details>
