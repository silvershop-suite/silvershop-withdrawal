<%t SilverShop\Withdrawal\Email\WithdrawalConfirmationEmail.Heading "We have received your withdrawal" %>

<%t SilverShop\Withdrawal\Email\WithdrawalConfirmationEmail.Intro "This is what you told us. Keep this email as your proof." %>

<%t SilverShop\Withdrawal\WithdrawalPage.ConfirmIntro "I withdraw from this purchase:" %>
<%t SilverShop\Withdrawal\Form\WithdrawalStartForm.OrderNumber "Order number" %>: $Statement.OrderNumber
<%t SilverShop\Withdrawal\Form\WithdrawalBaseForm.Name "Name" %>: $Statement.Name
<% if $Statement.Reason %><%t SilverShop\Withdrawal\WithdrawalPage.Reason "Reason" %>: $Statement.Reason
<% end_if %><%t SilverShop\Withdrawal\WithdrawalPage.ConfirmedAt "Received on" %>: $WithdrawalRequest.ReceivedAt.Nice
<%t SilverShop\Withdrawal\WithdrawalPage.Reference "Reference" %>: $WithdrawalRequest.Reference
<% if $WithdrawableItems %>
<% loop $WithdrawableItems %>- $Quantity x $TableTitle
<% end_loop %><% end_if %>
<% if not $Order %><%t SilverShop\Withdrawal\WithdrawalPage.StartNext "The shop checks the details and contacts you." %> <%t SilverShop\Withdrawal\Email\WithdrawalConfirmationEmail.NotYou "Didn't send this yourself? Then let the shop know." %>

<% end_if %><%t SilverShop\Withdrawal\WithdrawalPage.RefundNote "With a valid withdrawal the shop pays back within 14 days. It may wait until the products are back, or until you show that you have sent them." %>

$SiteConfig.Title
