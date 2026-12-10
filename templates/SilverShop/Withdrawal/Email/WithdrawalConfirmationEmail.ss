<%-- Confirms to the customer what was stated and when. Uses core's shared email header and footer, so it looks like the
     other emails of the shop. $Order and $WithdrawableItems are only there for a withdrawal from the order's own page. --%>
<% include SilverShop\Includes\OrderEmailHeader Modifier="withdrawal" %>
                        <tr>
                            <th class="silvershop-email__title-cell" scope="col" colspan="2">
                                <% if $SiteConfig.ShopEmailBrand %>$SiteConfig.ShopEmailBrand<% else %><span class="silvershop-email__brand">$SiteConfig.Title</span><% end_if %>
                                <h1 class="silvershop-email__title"><%t SilverShop\Withdrawal\Email\WithdrawalConfirmationEmail.Heading "We have received your withdrawal" %></h1>
                            </th>
                        </tr>
                        <tr>
                            <td class="silvershop-email__intro silvershop-typography" colspan="2">
                                <p><%t SilverShop\Withdrawal\Email\WithdrawalConfirmationEmail.Intro "This is what you told us. Keep this email as your proof." %></p>
                                <p><strong><%t SilverShop\Withdrawal\WithdrawalPage.ConfirmIntro "I withdraw from this purchase:" %></strong></p>
                                <p><%t SilverShop\Withdrawal\Form\WithdrawalStartForm.OrderNumber "Order number" %>: $Statement.OrderNumber<br>
                                    <%t SilverShop\Withdrawal\Form\WithdrawalBaseForm.Name "Name" %>: $Statement.Name<br>
                                    <% if $Statement.Reason %><%t SilverShop\Withdrawal\WithdrawalPage.Reason "Reason" %>: $Statement.Reason<br><% end_if %>
                                    <%t SilverShop\Withdrawal\WithdrawalPage.ConfirmedAt "Received on" %>: $WithdrawalRequest.ReceivedAt.Nice<br>
                                    <%t SilverShop\Withdrawal\WithdrawalPage.Reference "Reference" %>: $WithdrawalRequest.Reference</p>
                                <% if $WithdrawableItems %>
                                    <table class="silvershop-receipt" role="presentation">
                                        <% loop $WithdrawableItems %>
                                            <tr><td class="silvershop-receipt__cell">$Quantity &times; $TableTitle</td></tr>
                                        <% end_loop %>
                                    </table>
                                <% end_if %>
                                <% if not $Order %><p><%t SilverShop\Withdrawal\WithdrawalPage.StartNext "The shop checks the details and contacts you." %> <%t SilverShop\Withdrawal\Email\WithdrawalConfirmationEmail.NotYou "Didn't send this yourself? Then let the shop know." %></p><% end_if %>
                                <p><%t SilverShop\Withdrawal\WithdrawalPage.RefundNote "With a valid withdrawal the shop pays back within 14 days. It may wait until the products are back, or until you show that you have sent them." %></p>
                            </td>
                        </tr>
<% include SilverShop\Includes\OrderEmailFooter %>
