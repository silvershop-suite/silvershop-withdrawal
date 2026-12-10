<%t SilverShop\Withdrawal\Email\WithdrawalShopEmail.Heading "A customer withdrew from a purchase" %>

<% if not $Order %><%t SilverShop\Withdrawal\Email\WithdrawalShopEmail.NoOrder "No order has both this number and this email address. Look for the order yourself: the withdrawal can still be valid." %>

<% end_if %><%t SilverShop\Withdrawal\Form\WithdrawalStartForm.OrderNumber "Order number" %>: $Statement.OrderNumber
<%t SilverShop\Withdrawal\Form\WithdrawalBaseForm.Name "Name" %>: $Statement.Name
<%t SilverShop\Withdrawal\Form\WithdrawalForm.ContactEmail "Email address" %>: $WithdrawalRequest.ContactEmail
<% if $Statement.Reason %><%t SilverShop\Withdrawal\WithdrawalPage.Reason "Reason" %>: $Statement.Reason
<% end_if %><%t SilverShop\Withdrawal\WithdrawalPage.ConfirmedAt "Received on" %>: $WithdrawalRequest.ReceivedAt.Nice
<%t SilverShop\Withdrawal\Model\WithdrawalRequest.PeriodSummary "In time" %>: $WithdrawalRequest.PeriodSummary
<% if $IsFromStartPage %>
<%t SilverShop\Withdrawal\Model\WithdrawalRequest.db_Source "Came in through" %>: <%t SilverShop\Withdrawal\Model\WithdrawalRequest.SourceStart "Start page. Anybody who knows the order number and the email address can fill that in." %>
<% end_if %><% if not $WithdrawalRequest.AcknowledgedAt %>
<%t SilverShop\Withdrawal\Email\WithdrawalShopEmail.NoCopy "The customer got no email with a copy. Send a confirmation yourself." %>
<% end_if %>
<%t SilverShop\Withdrawal\Email\WithdrawalShopEmail.Open "Open in the CMS" %>: $CMSLink
<% if $IsLastForNow %>
<%t SilverShop\Withdrawal\Email\WithdrawalShopEmail.Last "Many withdrawals came in. You get no more emails about them for an hour; they are all in the CMS." %>
<% end_if %>
