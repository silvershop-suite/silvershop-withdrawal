<%-- The forms of this module. Class names of Silverstripe's own forms and of Bootstrap, so the site's styling applies;
     hint and error have an id, so a screen reader reads them with the field. --%>
<form $AttributesHTML>
    <% if $Message %><p id="{$FormName}_error" class="message $MessageType alert alert-danger silvershop-withdrawal__message" role="alert">$Message</p><% end_if %>
    <% loop $Fields %>
        <% if $Type == 'hidden' %>
            $Field
        <% else_if $Name == 'WithdrawalExtra' %>
            <%-- For spam robots. People don't see it; the stylesheet puts it out of sight. --%>
            <div class="silvershop-withdrawal__extra" aria-hidden="true"><label for="$ID">$Title</label> $Field</div>
        <% else %>
            <div id="$HolderID" class="field mb-3 silvershop-withdrawal__field<% if $Message %> silvershop-withdrawal__field--error<% end_if %>">
                <label class="form-label" for="$ID">$Title</label>
                $Field
                <% if $Message %><p id="{$ID}_error" class="message $MessageType silvershop-withdrawal__error">$Message</p><% end_if %>
                <% if $Description %><p id="{$ID}_hint" class="description form-text">$Description</p><% end_if %>
            </div>
        <% end_if %>
    <% end_loop %>
    <div class="btn-toolbar"><% loop $Actions %>$Field<% end_loop %></div>
</form>
