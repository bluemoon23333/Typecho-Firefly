# Typecho-Firefly

把 [Firefly](https://github.com/CuteLeaf/Firefly) 的卡片布局、动态横幅和阅读体验带到 Typecho。文章、独立页面和评论都由 Typecho 管理，修改外观后保存即可生效。

[下载安装包](https://github.com/bluemoon23333/Typecho-Firefly/releases/latest) · [移植版配置指南](docs/guide.md) · [个人网站](https://blog.polaris2333.top/) · [Firefly 原版文档](https://docs-firefly.cuteleaf.cn/)

![Firefly 原版示例站的桌面布局](usr/themes/firefly/screenshot.png)

*上图来自 [Firefly 示例站](https://firefly.cuteleaf.cn/)。安装包保留站点自己的内容，壁纸、头像、歌单等可在后台设置。*

## 安装

主分支 1.0.7 更新了[友链与独立页面编辑器](docs/guide.md#友链管理)，支持[随机选取并固定封面](docs/guide.md#随机封面)。使用未发布的功能时，请从[主分支](https://github.com/bluemoon23333/Typecho-Firefly/archive/refs/heads/main.zip)解压出 `usr` 目录，按下方步骤安装。已安装旧版请先看[升级步骤](docs/guide.md#升级与备份)。

1. 备份站点后，将发行包中的 `usr` 合并到 Typecho 根目录。已有站点请保留自己的上传目录、主题和其他插件。
2. 在 **控制台 → 外观** 启用 **Typecho-Firefly**，在 **控制台 → 插件** 启用 **FireflyCore**。
3. 打开 **设置外观**，预览并初始化需要的独立页面，随后调整导航、资料卡和壁纸。

已测试环境为 Typecho 1.3.0、PHP 8.3、MySQL 8.0。安装包包含编译资源，无需在服务器安装 Node.js。旧版升级请先看[升级步骤](docs/guide.md#升级与备份)。

## 在 Typecho 上使用

| 位置 | 可以做什么 |
| --- | --- |
| 设置外观 | 搜索选项、调整两级导航和图标、编排侧栏、导入导出配置 |
| 撰写文章 | 设置封面与摘要、系列顺序、目录、来源和许可 |
| 独立页面 | 管理归档、分类、标签、系列、友链、留言板和打赏内容 |
| 原生评论 | 使用现有审核和回复关系，支持分类表情、默认头像、预览、无刷新提交、回复计数和自愿订阅回复通知。参阅[评论设置建议](docs/comments.md) |
| FireflyCore | 补充置顶排序、即时搜索、缩略图、分享图、站点清单、评论点赞、昵称首字和随机头像与回复邮件 |

## 前端开发

在仓库根目录运行 `npm ci` 和 `npm run build`。源文件位于 [frontend](frontend)，构建结果写入 [主题资源目录](usr/themes/firefly/assets/build)。部署时只需要 `usr/themes/firefly` 和 `usr/plugins/FireflyCore`。

## 来源

基于 CuteLeaf 的 Firefly 6.17.0 移植，感谢 CuteLeaf、saicaca 及相关开源项目。评论交互参考 [Twikoo](https://github.com/twikoojs/twikoo)。上游代码许可见 [LICENSE-Firefly.txt](usr/themes/firefly/LICENSE-Firefly.txt)，字体、图标和其他资源来源见 [NOTICE.txt](usr/themes/firefly/NOTICE.txt)。
