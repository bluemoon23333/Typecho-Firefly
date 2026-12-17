# Typecho-Firefly

为 Typecho 1.3 移植的 [Firefly](https://github.com/CuteLeaf/Firefly) 博客主题。用后台配置首页、文章封面和独立页面，保留 Typecho 原生写作与评论流程。配套插件 FireflyCore 提供本地图片优化、即时搜索和评论互动。

[下载 2.0.0 安装包](https://github.com/bluemoon23333/Typecho-Firefly/releases/download/v2.0.0/Typecho-Firefly-2.0.0.zip) · [发布记录](https://github.com/bluemoon23333/Typecho-Firefly/releases) · [升级与备份](docs/guide.md#升级与备份) · [配置指南](docs/guide.md) · [个人网站](https://blog.polaris2333.top/)

![Typecho-Firefly 2.0 文章页，标题、摘要和阅读信息置于封面上方](docs/images/article.jpg)

## 2.0 新功能

| 功能 | 在哪里使用 |
| --- | --- |
| [本地附件图片优化](docs/guide.md#本地附件图片优化) | 在「管理 → 文件」查看各档图片，单张处理或批量更新历史附件。正文按屏幕选取 AVIF 或 WebP，灯箱打开原尺寸主图 |
| [首页最新文章叠卡](docs/guide.md#全屏最新文章叠卡) | 在「壁纸与特效」开启全屏叠卡，展示最近五篇公开文章，支持鼠标、触屏和键盘 |
| [文章封面与标题](docs/guide.md#详情封面与文章标题) | 在「封面与图片」让文章封面替换当前页壁纸，选择标题、摘要和阅读信息的布局与对齐方式 |

![全屏首页的最新文章叠卡](docs/images/home.jpg)

### 旧文章的图片怎么处理

「附件图片预生成与替换」默认关闭。开启后，新上传的本地图片自动生成多个尺寸，WebP、AVIF 和原尺寸 WebP 主图的质量可以分别设置。历史文章无需逐篇编辑。每张图片仍对应一条附件记录，外链和未登记的文件不参与处理。

> [!WARNING]
> 转换成功会删除非 WebP 源文件，保留同分辨率的有损 WebP 主图。已有 WebP 主图保持原样。请先在站外备份数据库和上传目录，用单张附件检查显示效果及旧直链，再开始批量处理。详见[迁移与回退说明](docs/guide.md#本地附件图片优化)。

![文件管理中每张图片的预生成状态](docs/images/attachments.png)

## 安装

在 [Releases](https://github.com/bluemoon23333/Typecho-Firefly/releases/latest) 下载 **Typecho-Firefly-2.0.0.zip**。安装包内含主题、FireflyCore 和编译好的前端资源，服务器无需安装 Node.js。

1. 备份站点后，将发行包中的 `usr` 合并到 Typecho 根目录。已有站点请保留自己的上传目录、主题和其他插件。
2. 在 **控制台 → 外观** 启用 **Typecho-Firefly**，在 **控制台 → 插件** 启用 **FireflyCore**。
3. 打开 **设置外观**，预览并初始化需要的独立页面，随后调整导航、资料卡和壁纸。

**从 1.x 升级**时，请先停用旧 FireflyCore，替换主题与插件两个目录，再启用 FireflyCore 以注册新路由和管理页功能。升级本身不会转换历史图片。[完整升级步骤](docs/guide.md#升级与备份)

2.0.0 安装包在 Typecho 1.3.0、PHP 8.3 和 SQLite 环境验证。启用附件优化需要 PHP GD 支持 WebP，生成 AVIF 还需要相应编解码能力。带 EXIF 的 JPEG 需要 PHP exif 扩展。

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
