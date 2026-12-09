<%-- Confirms a withdrawal (right of withdrawal) to the customer.
     Rides core's shared shop-email shell (SilverShop\Includes\OrderEmailHeader / OrderEmailFooter), so it has the
     same header, footer and look as the other shop emails; overriding the shell restyles them all. --%>
<% include SilverShop\Includes\OrderEmailHeader Modifier="withdrawal" %>
                        <tr>
                            <th class="silvershop-email__title-cell" scope="col" colspan="2">
                                <% if $SiteConfig.ShopEmailBrand %>$SiteConfig.ShopEmailBrand<% else %><span class="silvershop-email__brand">$SiteConfig.Title</span><% end_if %>
                                <h1 class="silvershop-email__title"><%t SilverShop\Withdrawal\Email\WithdrawalConfirmationEmail.Heading "Your withdrawal is confirmed" %></h1>
                            </th>
                        </tr>
                        <tr>
                            <td class="silvershop-email__intro silvershop-typography" colspan="2">
                                <p><%t SilverShop\Withdrawal\Email\WithdrawalConfirmationEmail.Intro "We have recorded your withdrawal from the purchase below. Keep this email as your confirmation." %></p>
                                <% if $Order %><p><strong><%t SilverShop\Withdrawal\Email\WithdrawalConfirmationEmail.Order "Order" %> $Order.Reference</strong></p><% end_if %>
                                <p><%t SilverShop\Withdrawal\Email\WithdrawalConfirmationEmail.Reference "Withdrawal reference" %>: $WithdrawalRequest.Token<br>
                                    <%t SilverShop\Withdrawal\Email\WithdrawalConfirmationEmail.ConfirmedAt "Confirmed at" %>: $WithdrawalRequest.ConfirmedAt.Nice</p>
                                <% if $WithdrawableItems %>
                                    <table class="silvershop-receipt" role="presentation">
                                        <% loop $WithdrawableItems %>
                                            <tr><td class="silvershop-receipt__cell">$TableTitle</td><td class="silvershop-receipt__cell" style="text-align:right;">$Quantity &times;</td></tr>
                                        <% end_loop %>
                                    </table>
                                <% end_if %>
                                <p style="margin:14px 0;padding:12px 14px;border:1px solid #e5e5e5;background:#f8f8f8;"><%t SilverShop\Withdrawal\Email\WithdrawalConfirmationEmail.RefundNote "Any refund due is returned within 14 days. The exact timing and any return conditions follow the shop policy." %></p>
                                <p style="margin:18px 0 0;color:#888888;font-size:12px;"><%t SilverShop\Withdrawal\Email\WithdrawalConfirmationEmail.Fineprint "This confirms your statutory right of withdrawal. The precise terms are set by the shop and applicable law." %></p>
                            </td>
                        </tr>
<% include SilverShop\Includes\OrderEmailFooter %>
