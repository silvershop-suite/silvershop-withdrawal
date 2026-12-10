<%-- Inform-at-purchase notice (CRD Art. 6(1)(h) + 11a): the existence of the right of withdrawal and how to use it. For
     the checkout and the order email. With an $Order it links to that order, otherwise to the start page. --%>
<div class="withdrawal-notice">
    <p><%t SilverShop\Withdrawal\Includes\WithdrawalNotice.Text "You have the right to withdraw from this purchase within 14 days. You can use the withdrawal function to do so online." %></p>
    <p><a href="<% if $Order && $Order.WithdrawalLink %>$Order.WithdrawalLink<% else %>$WithdrawalStartLink<% end_if %>">$WithdrawalLabel</a></p>
</div>
