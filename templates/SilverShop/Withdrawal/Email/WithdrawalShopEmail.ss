<%-- Tells the shop that a customer withdrew. Uses core's shared email header and footer. --%>
<% include SilverShop\Includes\OrderEmailHeader Modifier="withdrawal-shop" %>
                        <tr>
                            <th class="silvershop-email__title-cell" scope="col" colspan="2">
                                <h1 class="silvershop-email__title"><%t SilverShop\Withdrawal\Email\WithdrawalShopEmail.Heading "A customer withdrew from a purchase" %></h1>
                            </th>
                        </tr>
                        <tr>
                            <td class="silvershop-email__intro silvershop-typography" colspan="2">
                                <% if not $Order %><p><strong><%t SilverShop\Withdrawal\Email\WithdrawalShopEmail.NoOrder "No order has both this number and this email address. Look for the order yourself: the withdrawal can still be valid." %></strong></p><% end_if %>
                                <p><%t SilverShop\Withdrawal\Form\WithdrawalStartForm.OrderNumber "Order number" %>: $Statement.OrderNumber<br>
                                    <%t SilverShop\Withdrawal\Form\WithdrawalBaseForm.Name "Name" %>: $Statement.Name<br>
                                    <%t SilverShop\Withdrawal\Form\WithdrawalForm.ContactEmail "Email address" %>: $WithdrawalRequest.ContactEmail<br>
                                    <% if $Statement.Reason %><%t SilverShop\Withdrawal\WithdrawalPage.Reason "Reason" %>: $Statement.Reason<br><% end_if %>
                                    <%t SilverShop\Withdrawal\WithdrawalPage.ConfirmedAt "Received on" %>: $WithdrawalRequest.ReceivedAt.Nice<br>
                                    <%t SilverShop\Withdrawal\Model\WithdrawalRequest.PeriodSummary "In time" %>: $WithdrawalRequest.PeriodSummary</p>
                                <% if $IsFromStartPage %><p><%t SilverShop\Withdrawal\Model\WithdrawalRequest.db_Source "Came in through" %>: <%t SilverShop\Withdrawal\Model\WithdrawalRequest.SourceStart "Start page. Anybody who knows the order number and the email address can fill that in." %></p><% end_if %>
                                <% if not $WithdrawalRequest.AcknowledgedAt %><p><%t SilverShop\Withdrawal\Email\WithdrawalShopEmail.NoCopy "The customer got no email with a copy. Send a confirmation yourself." %></p><% end_if %>
                                <p><a href="$CMSLink"><%t SilverShop\Withdrawal\Email\WithdrawalShopEmail.Open "Open in the CMS" %></a></p>
                                <% if $IsLastForNow %><p><%t SilverShop\Withdrawal\Email\WithdrawalShopEmail.Last "Many withdrawals came in. You get no more emails about them for an hour; they are all in the CMS." %></p><% end_if %>
                            </td>
                        </tr>
<% include SilverShop\Includes\OrderEmailFooter %>
