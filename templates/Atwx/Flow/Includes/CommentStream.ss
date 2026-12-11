<%-- Comments of a record as a stream (CommentSubController with display: stream):
     tasks of the record by kind, then the comments with filters, selection and entries. --%>
<% if $Top.ShowTasks %>
<section class="fdk-tasks mb-6" aria-labelledby="fdk-tasks-title-$Top.ParentID">
    <div class="flex items-center justify-between gap-2 flex-wrap mb-2">
        <h3 id="fdk-tasks-title-$Top.ParentID" class="font-semibold"><%t Atwx\Flow\Controller\CommentSubController.TASKS 'Tasks' %></h3>
        <% if $Top.TaskAddLinks %>
        <div class="flex items-center gap-1 flex-wrap">
            <% loop $Top.TaskAddLinks %>
            <button type="button" class="btn btn-ghost btn-xs bg-base-200" data-kind="$Kind"
                    hx-get="$Link" hx-target="#fdk-modal-content" hx-swap="innerHTML" hx-indicator="#fdk-modal-spinner"
                    onclick="document.getElementById('fdk-modal').showModal()"><i data-lucide="plus" class="size-3.5" aria-hidden="true"></i>$Title</button>
            <% end_loop %>
        </div>
        <% end_if %>
    </div>
    <% if $Top.TaskGroups %>
    <div class="flex flex-wrap gap-4">
        <% loop $Top.TaskGroups %>
        <div class="fdk-task-group flex-1 min-w-56" data-kind="$Kind">
            <h4 class="text-sm font-semibold mb-1">$Title ($Count)</h4>
            <ul class="flex flex-col gap-1">
                <% loop $Items %>
                <li id="fdk-task-$ID" class="fdk-task flex items-start gap-2 rounded-box bg-base-200/60 px-2 py-1<% if $IsDone %> opacity-60<% end_if %>">
                    <div class="flex-1 min-w-0 text-sm">
                        <% if $DueShort %><span class="font-semibold<% if $isOverdue %> text-error<% end_if %>">$DueShort</span><% end_if %>
                        <span class="break-words<% if $IsDone %> line-through<% end_if %>">$ShortText</span>
                        <% if $MemberInitials %><span class="badge badge-xs badge-ghost" title="$Member.Name.ATT">$MemberInitials</span><% end_if %>
                        <% if $CommentID %><i data-lucide="message-square" class="size-3 inline-block align-middle text-base-content/50" aria-label="<%t Atwx\Flow\Controller\CommentSubController.TASK_OF_COMMENT 'From a comment' %>"></i><% end_if %>
                    </div>
                    <% if $Top.canEdit %>
                    <div class="shrink-0 flex items-center">
                        <button type="button" class="fdk-task-done btn btn-ghost btn-xs btn-square"
                                title="<% if $IsDone %><%t Atwx\Flow\Controller\CommentSubController.REOPEN 'Open again' %><% else %><%t Atwx\Flow\Controller\CommentSubController.MARK_DONE 'Mark as done' %><% end_if %>"
                                aria-label="<% if $IsDone %><%t Atwx\Flow\Controller\CommentSubController.REOPEN 'Open again' %><% else %><%t Atwx\Flow\Controller\CommentSubController.MARK_DONE 'Mark as done' %><% end_if %>: $ShortText.ATT"
                                hx-post="$Top.ToggleTaskLink($ID)" hx-target="$Top.HtmxTarget" hx-swap="innerHTML"
                                hx-vals='{"SecurityID": "$Top.SecurityTokenValue"}'><i data-lucide="<% if $IsDone %>undo-2<% else %>check<% end_if %>" class="size-4" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-ghost btn-xs btn-square" title="<%t Atwx\SilverstripeFrontdeskKit\Controller\FrontdeskController.ACTION_EDIT 'Edit' %>"
                                aria-label="<%t Atwx\SilverstripeFrontdeskKit\Controller\FrontdeskController.ACTION_EDIT 'Edit' %>: $ShortText.ATT"
                                hx-get="$Top.TaskEditLink($ID)" hx-target="#fdk-modal-content" hx-swap="innerHTML" hx-indicator="#fdk-modal-spinner"
                                onclick="document.getElementById('fdk-modal').showModal()"><i data-lucide="pencil" class="size-3.5" aria-hidden="true"></i></button>
                    </div>
                    <% end_if %>
                </li>
                <% end_loop %>
            </ul>
        </div>
        <% end_loop %>
    </div>
    <% else %>
    <p class="text-sm text-base-content/50"><%t Atwx\Flow\Controller\CommentSubController.NO_TASKS 'No open tasks.' %></p>
    <% end_if %>
    <% if $Top.showsDoneTasks || $Top.DoneTaskCount %>
    <p class="fdk-tasks-done-toggle mt-2">
        <a href="$Top.DoneTasksToggleLink" hx-get="$Top.DoneTasksToggleLink" hx-target="$Top.HtmxTarget" hx-swap="innerHTML" class="link link-hover text-sm"><% if $Top.showsDoneTasks %><%t Atwx\Flow\Controller\CommentSubController.HIDE_DONE 'Hide done' %><% else %><%t Atwx\Flow\Controller\CommentSubController.SHOW_DONE_COUNT 'Show {count} done' count=$Top.DoneTaskCount %><% end_if %></a>
    </p>
    <% end_if %>
</section>
<% end_if %>
<%-- Selecting comments shows the actions for the selection. --%>
<div class="fdk-comments" onchange="if (event.target.matches('.fdk-comment-select')) { var n = this.querySelectorAll('.fdk-comment-select:checked').length; this.querySelectorAll('.fdk-comment-bulk').forEach(function (e) { e.classList.toggle('hidden', !n); }); }">
<div class="flex items-center justify-between mb-2 gap-2 flex-wrap">
    <p class="fdk-count">$Items.TotalItems <%t Atwx\SilverstripeFrontdeskKit\Controller\FrontdeskController.LABEL_RECORDS 'records' %></p>
    <div class="flex items-center gap-2">
        <% if $Top.canEdit && $Items.TotalItems %>
        <form id="$Top.StreamBulkForm" class="fdk-comment-bulk hidden flex items-center gap-1" hx-target="$Top.HtmxTarget" hx-swap="innerHTML">
            <input type="hidden" name="SecurityID" value="$Top.SecurityTokenValue">
            <% if $Top.ShowArchive %>
            <button type="button" class="btn btn-ghost btn-sm" hx-post="$Top.Link('archiveselected')"><i data-lucide="archive" class="size-4" aria-hidden="true"></i><%t Atwx\Flow\Controller\CommentSubController.ARCHIVE_SELECTED 'Archive selected' %></button>
            <% end_if %>
            <button type="button" class="btn btn-ghost btn-sm" hx-post="$Top.Link('deleteselected')"
                    hx-confirm="<%t Atwx\Flow\Controller\CommentSubController.CONFIRM_DELETE_SELECTED 'Delete the selected comments?' %>"><i data-lucide="trash-2" class="size-4" aria-hidden="true"></i><%t Atwx\Flow\Controller\CommentSubController.DELETE_SELECTED 'Delete selected' %></button>
        </form>
        <% end_if %>
        <% if $Top.canAdd %>
        <button type="button"
                class="btn btn-primary btn-sm"
                hx-get="$Top.Link('add')"
                hx-target="#fdk-modal-content"
                hx-swap="innerHTML"
                hx-indicator="#fdk-modal-spinner"
                onclick="document.getElementById('fdk-modal').showModal()">
            <%t Atwx\SilverstripeFrontdeskKit\Controller\FrontdeskController.ACTION_NEW 'New' %>
        </button>
        <% end_if %>
    </div>
</div>
<% if $Message %><div role="status" class="alert alert-success mb-2">$Message</div><% end_if %>

<% if $Top.StreamScopes || $Top.TypeChips || $Top.ReferenceFilter %>
<div class="fdk-comment-filters flex flex-wrap items-center gap-2 mb-3">
    <% loop $Top.StreamScopes %>
    <a href="$Link" hx-get="$Link" hx-target="$Top.HtmxTarget" hx-swap="innerHTML"
       class="fdk-stream-scope btn btn-sm rounded-full<% if $Active %> btn-neutral<% else %> btn-ghost bg-base-200<% end_if %>"<% if $Active %> aria-current="true"<% end_if %>>$Title</a>
    <% end_loop %>
    <% loop $Top.TypeChips %>
    <a href="$Link" hx-get="$Link" hx-target="$Top.HtmxTarget" hx-swap="innerHTML"
       class="btn btn-sm rounded-full<% if $Active %> btn-neutral<% else %> btn-ghost bg-base-200<% end_if %>"<% if $Active %> aria-current="true"<% end_if %>><% if $Icon %><i data-lucide="$Icon" class="size-4" aria-hidden="true"></i><% end_if %>$Title</a>
    <% end_loop %>
    <% if $Top.ReferenceFilter %>
    <select class="select select-sm w-auto" name="ref" aria-label="$Top.ReferencesTitle.ATT"
            onchange="htmx.ajax('GET', this.value, {target: '$Top.HtmxTarget', swap: 'innerHTML'})">
        <% loop $Top.ReferenceFilter %>
        <option value="$Link.ATT"<% if $Selected %> selected<% end_if %>>$Title</option>
        <% end_loop %>
    </select>
    <% end_if %>
</div>
<% end_if %>

<% if $Top.canEdit && $Items.TotalItems %>
    <% include Atwx\\Flow\\Includes\\CommentStreamEntries BulkForm=$Top.StreamBulkForm, WithButtons=1 %>
<% else %>
    <% include Atwx\\Flow\\Includes\\CommentStreamEntries %>
<% end_if %>

<% if $Top.ShowArchive %><% if $Top.showsArchived || $Top.ArchivedCount %>
<p class="fdk-comment-archive-toggle mt-3">
    <a href="$Top.ArchivedToggleLink" hx-get="$Top.ArchivedToggleLink" hx-target="$Top.HtmxTarget" hx-swap="innerHTML" class="link link-hover text-sm"><% if $Top.showsArchived %><%t Atwx\Flow\Controller\CommentSubController.HIDE_ARCHIVED 'Hide archived' %><% else %><%t Atwx\Flow\Controller\CommentSubController.SHOW_ARCHIVED_COUNT 'Show {count} archived' count=$Top.ArchivedCount %><% end_if %></a>
</p>
<% end_if %><% end_if %>
</div>

<% if $Items.MoreThanOnePage %>
<div class="fdk-pagination flex justify-center mt-4">
    <div class="join">
        <% if $Items.NotFirstPage %>
            <a class="join-item btn btn-sm" href="$Items.PrevLink" hx-get="$Items.PrevLink" hx-target="$Top.HtmxTarget" hx-swap="innerHTML">«</a>
        <% end_if %>
        <% loop $Items.PaginationSummary %>
            <% if $CurrentBool %>
                <button class="join-item btn btn-sm btn-active">$PageNum</button>
            <% else_if $Link %>
                <a class="join-item btn btn-sm" href="$Link" hx-get="$Link" hx-target="$Top.HtmxTarget" hx-swap="innerHTML">$PageNum</a>
            <% else %>
                <button class="join-item btn btn-sm btn-disabled">…</button>
            <% end_if %>
        <% end_loop %>
        <% if $Items.NotLastPage %>
            <a class="join-item btn btn-sm" href="$Items.NextLink" hx-get="$Items.NextLink" hx-target="$Top.HtmxTarget" hx-swap="innerHTML">»</a>
        <% end_if %>
    </div>
</div>
<% end_if %>
