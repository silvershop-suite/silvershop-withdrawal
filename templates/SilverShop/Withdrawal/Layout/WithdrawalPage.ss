<%-- The withdrawal page of one order, for who can open that order. --%>
<div class="silvershop-withdrawal">
    <h1>$Title</h1>
    <% if $IsComplete %>
        <p role="status"><%t SilverShop\Withdrawal\WithdrawalPage.CompleteIntro "We have received your withdrawal." %></p>
        <% include SilverShop\Withdrawal\Includes\WithdrawalReceived %>
    <% else %>
        <% with $Order %>
            <h2><%t SilverShop\Withdrawal\WithdrawalPage.OrderLabel "Order" %> $Reference</h2>
            <p>$WithdrawalText</p>
            <% if $WithdrawalState == 'expired' %>
                <p><a href="$WithdrawalStartLink">$WithdrawalInfo.LinkTitle</a></p>
            <% end_if %>
            <% if $WithdrawalState == 'open' || $WithdrawalState == 'exempt' %>
                <ul class="silvershop-withdrawal__items">
                    <% loop $Items %>
                        <li>
                            $Quantity &times; $TableTitle
                            <% if not $IsWithdrawable %><br><small><%t SilverShop\Withdrawal\WithdrawalPage.ExemptTag "Can't be withdrawn:" %> $WithdrawalExemptReasonText</small><% end_if %>
                        </li>
                    <% end_loop %>
                </ul>
            <% end_if %>
        <% end_with %>
        <% if $Order.CanWithdraw %>
            $WithdrawalForm
        <% else_if $ShopContactEmail %>
            <p><%t SilverShop\Withdrawal\WithdrawalPage.Questions "Questions? Email the shop:" %> <a href="mailto:$ShopContactEmail.ATT">$ShopContactEmail</a></p>
        <% end_if %>
    <% end_if %>
</div>
