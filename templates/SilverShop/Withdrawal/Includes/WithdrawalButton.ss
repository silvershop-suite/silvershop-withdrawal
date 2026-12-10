<%-- The withdrawal button of one order, or why there is none. Include it where $Order is available (thank-you page, order
     in the account). Plain markup for the site to style; for a look of your own, use $Order.WithdrawalInfo. --%>
<% if $Order && $Order.WithdrawalState != 'none' %><% with $Order.WithdrawalInfo %>
    <div class="silvershop-withdrawal-button silvershop-withdrawal-button--$State">
        <% if $CanWithdraw %><p><a class="btn btn-secondary" href="$Link">$LinkTitle</a></p><% end_if %>
        <% loop $Lines %><p>$Text</p><% end_loop %>
        <% if $Link && not $CanWithdraw %><p><a href="$Link">$LinkTitle</a></p><% end_if %>
    </div>
<% end_with %><% end_if %>
