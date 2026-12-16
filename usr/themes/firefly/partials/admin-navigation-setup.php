<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
$labels = ['linked'=>'保留当前目标','create'=>'新建公开模板页','reuse'=>'绑定已有普通页面',
    'unavailable'=>'已有页面暂不可用','disabled'=>'模板已关闭','choose'=>'请从绑定列表选择关于页'];
$changes = array_intersect(array_column($plan,'status'),['create','reuse']);
?>
<style>
    .typecho-option .ff-apply-preview { display: none; }
    .typecho-option:has(input:checked) > .ff-apply-preview { display: inline-block; }
</style>
<?php if ($changes): ?>
<p class="description">首次使用可在下方初始化「文章」「社交」「关于」分组。头像和分类、标签的「更多」会指向对应的公开页面。自定义菜单按已有配置显示。</p>
<?php endif; ?>
<details class="typecho-option" data-ff-navigation-setup>
    <summary>预览导航页面初始化<?php if ($changes): ?>（<?= count($changes) ?> 项待确认）<?php endif; ?></summary>
    <p>请核对各页面的用途。新页面使用空白模板，关于正文、友链和打赏资料可以在后台继续填写。</p>
    <table class="typecho-list-table">
        <thead><tr><th scope="col">用途</th><th scope="col">操作</th><th scope="col">页面</th></tr></thead>
        <tbody>
        <?php foreach ($plan as $role=>$row): ?>
        <tr data-role="<?= ff_e($role) ?>" data-status="<?= ff_e($row['status']) ?>">
            <th scope="row"><?= ff_e(ff_t($role)) ?></th>
            <td><?= ff_e($labels[$row['status']]) ?></td>
            <td><?php if ($row['status']==='create'): ?><?= ff_e($row['title']) ?> · <?= ff_e($row['slug']) ?>
            <?php elseif (isset($row['cid'])): ?>
                <a href="<?= ff_e(\Typecho\Common::url('write-page.php?cid='.$row['cid'],\Widget\Options::alloc()->adminUrl)) ?>"><?= ff_e($row['title'] ?? '查看已绑定页面') ?> (#<?= (int)$row['cid'] ?>)</a>
            <?php else: ?>—<?php endif; ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($changes): ?>
    <p><label><input type="checkbox" name="<?= \FireflyTheme\NavigationSetup::SUBMIT ?>" value="<?= ff_e(\FireflyTheme\NavigationSetup::fingerprint($plan)) ?>"> 按预览初始化页面</label></p>
    <p class="description">勾选后可直接确认，也可用页底「保存设置」。本次只处理导航页面，外观预设和其他编辑请分别保存。</p>
    <input type="submit" class="btn primary ff-apply-preview" value="确认初始化导航页面">
    <?php else: ?><p class="description">当前无需补建。页面变为公开后会按绑定规则识别。</p><?php endif; ?>
</details>
