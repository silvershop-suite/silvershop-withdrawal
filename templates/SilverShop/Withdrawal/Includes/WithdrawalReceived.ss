<%-- What was received and when. Scope: the page, with $WithdrawalRequest. --%>
<% with $WithdrawalRequest %>
    <dl class="silvershop-withdrawal__details">
        <dt><%t SilverShop\Withdrawal\WithdrawalPage.ConfirmedAt "Received on" %></dt><dd>$ReceivedAt.Nice</dd>
        <% if $OrderNumber %><dt><%t SilverShop\Withdrawal\Form\WithdrawalStartForm.OrderNumber "Order number" %></dt><dd>$OrderNumber</dd><% end_if %>
        <% if $Name %><dt><%t SilverShop\Withdrawal\Form\WithdrawalBaseForm.Name "Name" %></dt><dd>$Name</dd><% end_if %>
        <% if $ReasonText %><dt><%t SilverShop\Withdrawal\WithdrawalPage.Reason "Reason" %></dt><dd class="silvershop-withdrawal__text">$ReasonText</dd><% end_if %>
        <dt><%t SilverShop\Withdrawal\WithdrawalPage.Reference "Reference" %></dt><dd>$Reference</dd>
    </dl>
    <% if $AcknowledgedAt %>
        <p><%t SilverShop\Withdrawal\WithdrawalPage.EmailedTo "A copy has been emailed to" %> $ContactEmail.</p>
    <% else %>
        <p class="message warning alert alert-warning silvershop-withdrawal__message"><%t SilverShop\Withdrawal\WithdrawalPage.NotEmailed "We couldn't email you a copy. Print or save this page as your proof. The shop did receive the withdrawal." %></p>
    <% end_if %>
<% end_with %>
<p><%t SilverShop\Withdrawal\WithdrawalPage.RefundNote "With a valid withdrawal the shop pays back within 14 days. It may wait until the products are back, or until you show that you have sent them." %></p>
