# 管理端组件

先按页面的任务选择组件，再填入字段、操作和业务状态。页面说明、查询参数、权限和 API 由页面拥有，共享组件负责布局或已有通用交互。

## 按区域选组件

| 区域 | 组件 | 定制入口 |
| --- | --- | --- |
| 位置导航 | Scaffold Web 的 `Breadcrumb`，Platform 的 `PlatformBreadcrumb` | 首页含图标和工作台链接。Web 接收 Shell 解析的菜单路径，平台使用当前视图标题 |
| 页面和页头 | Web Core 的 `PageContent`、`PageHeader` | 用默认插槽放 `h1` 与一句说明，`actions` 放新增或当前页面的保存 |
| 查询 | Web Core 的 `PageToolbar` 与 Element Plus 表单 | `label` 描述查询范围，`pa-page-query` 提供内缩下分隔线，条件、提交和重置由调用页定义 |
| 表格上方 | Scaffold Web 的 `TableResultsToolbar` | `hint` 放结果提示，可留空，`actions` 放已有结果操作 |
| 表格操作菜单 | Scaffold Web 的 `TableActionsMenu` | `label` 是触发按钮文字，默认插槽接受 Element Plus 下拉项，`command` 沿用 Element Plus 的命令事件 |
| 查询和表格组合 | Scaffold Web 的 `CrudPage` | `search`、`toolbar-left`、`toolbar` 和 `columns` 用于接入现有筛选、提示、操作和列 |
| 多组设置 | Element Plus 的 `el-tabs` 和 `el-tab-pane` | 使用 `pa-page-stack` 排列页头和内容，`pa-page-tabs` 将标签与对应正文放在同一张卡片中，状态和保存由页面负责 |

列表也可以只使用表格上方的两个组件，自行选择普通表格、树表或卡片结果。表格操作菜单里的导出、导入和回收站接入该页面已有的权限和接口。带回收站的页面切换到现有软删除列表，恢复动作按其业务合同执行。

## 列表页面示例

```vue
<PageContent class="pa-list-page">
  <PageHeader>
    <h1>{{ title }}</h1>
    <p class="pa-page-header__description">{{ description }}</p>
    <template #actions>
      <el-button v-if="canCreate" type="primary" @click="openCreate">
        新增
      </el-button>
    </template>
  </PageHeader>

  <el-card class="general-card">
    <PageToolbar class="pa-page-query" label="筛选记录">
      <!-- 领域查询表单 -->
    </PageToolbar>

    <TableResultsToolbar>
      <template #hint>{{ resultsHint }}</template>
      <template v-if="canExport" #actions>
        <TableActionsMenu label="表格操作" @command="openExport">
          <el-dropdown-item command="export">导出</el-dropdown-item>
        </TableActionsMenu>
      </template>
    </TableResultsToolbar>
    <!-- 领域表格、反馈和分页 -->
  </el-card>
</PageContent>
```

成员管理和操作日志是这个结构的实际调用入口。岗位管理使用 `CrudPage` 组合表格。用户设置演示同一个页头如何随页签切换保存目标。

## 定制与替换

- 只改页边距、标题、表格表头或密度时，先用 [界面规范](ui-guidelines.md) 中的主题变量与公共类。应用样式覆盖用业务作用域。
- 布局仍适用时，通过插槽换内容和操作。独立工作区可以组合更适合的组件，保留标题、权限、反馈和响应式验证。
- 与产品无关的底层组件由 Web Core 维护。脚手架的页面组合和样式由 Scaffold 维护。模块和业务应用通过正式依赖使用组件，并各自负责领域规则。
- 给 AI 或新开发者分配页面任务时，明确目标版本、现有页面样例、允许改动的源码归属和验收场景。先核对当前组件的真实用法，再实现并用实际页面验证。
