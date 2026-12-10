<%-- The start page for everybody, in three steps: the form, the confirmation, what was received. Shows only what the
     visitor typed, never anything of an order. --%>
<div class="silvershop-withdrawal">
    <h1>$Title</h1>
    <% if $IsComplete %>
        <p role="status"><%t SilverShop\Withdrawal\WithdrawalPage.StartNext "The shop checks the details and contacts you." %></p>
        <% include SilverShop\Withdrawal\Includes\WithdrawalReceived %>
    <% else_if $IsConfirm %>
        <% if $IsRefused %>
            <p class="message bad alert alert-danger silvershop-withdrawal__message" role="alert"><%t SilverShop\Withdrawal\WithdrawalPage.Refused "Not sent yet. Too many withdrawals came from your internet connection. Try again in an hour." %><% if $ShopContactEmail %> <%t SilverShop\Withdrawal\WithdrawalPage.RefusedEmail "Or email your withdrawal to the shop:" %> <a href="mailto:$ShopContactEmail.ATT">$ShopContactEmail</a><% end_if %></p>
        <% end_if %>
        <p><%t SilverShop\Withdrawal\WithdrawalPage.ConfirmIntro "I withdraw from this purchase:" %></p>
        <% with $Statement %>
            <dl class="silvershop-withdrawal__details">
                <dt><%t SilverShop\Withdrawal\Form\WithdrawalStartForm.OrderNumber "Order number" %></dt><dd>$OrderNumber</dd>
                <dt><%t SilverShop\Withdrawal\Form\WithdrawalBaseForm.Name "Name" %></dt><dd>$Name</dd>
                <dt><%t SilverShop\Withdrawal\Form\WithdrawalForm.ContactEmail "Email address" %></dt><dd>$ContactEmail</dd>
                <% if $Reason %><dt><%t SilverShop\Withdrawal\WithdrawalPage.Reason "Reason" %></dt><dd class="silvershop-withdrawal__text">$Reason</dd><% end_if %>
            </dl>
        <% end_with %>
        <p><a href="$WithdrawalStartLink"><%t SilverShop\Withdrawal\WithdrawalPage.Change "Change the details" %></a></p>
        $ConfirmForm
    <% else %>
        <% if $IsUnknownLink %><p class="message notice alert alert-info silvershop-withdrawal__message" role="status"><%t SilverShop\Withdrawal\WithdrawalPage.UnknownLink "This link doesn't open an order here. You can withdraw with the form below." %></p><% end_if %>
        <% if $IsForgotten %><p class="message notice alert alert-info silvershop-withdrawal__message" role="status"><%t SilverShop\Withdrawal\WithdrawalPage.Forgotten "Nothing has been sent yet. It took too long, so please fill in the form again." %></p><% end_if %>
        <p><%t SilverShop\Withdrawal\WithdrawalPage.StartIntro "Changed your mind about an order? You can tell the shop here, without an account. Next you check the details and confirm." %></p>
        $StartForm
    <% end_if %>
</div>
