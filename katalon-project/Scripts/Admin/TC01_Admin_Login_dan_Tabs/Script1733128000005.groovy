import com.kms.katalon.core.testobject.ConditionType
import com.kms.katalon.core.testobject.TestObject
import com.kms.katalon.core.webui.keyword.WebUiBuiltInKeywords as WebUI
import internal.GlobalVariable as GlobalVariable

def byCss(String css) {
    TestObject to = new TestObject(css)
    to.addProperty('css', ConditionType.EQUALS, css)
    return to
}

def byXpath(String xp) {
    TestObject to = new TestObject(xp)
    to.addProperty('xpath', ConditionType.EQUALS, xp)
    return to
}

WebUI.openBrowser('')
WebUI.maximizeWindow()
WebUI.navigateToUrl(GlobalVariable.baseUrl)

WebUI.waitForElementVisible(byCss('#welcome-email'), 10)
WebUI.setText(byCss('#welcome-email'), GlobalVariable.adminEmail)
WebUI.setText(byCss('#welcome-password'), GlobalVariable.demoPassword)
WebUI.click(byCss('form.welcome-login-form button[type="submit"]'))

WebUI.waitForElementVisible(byXpath("//button[contains(., 'Stations')]"), 15)
WebUI.verifyElementPresent(byXpath("//button[contains(., 'Operators')]"), 10)
WebUI.verifyElementPresent(byXpath("//button[contains(., 'Kelola Driver')]"), 10)
WebUI.verifyElementPresent(byXpath("//button[contains(., 'Metode Pembayaran')]"), 10)

WebUI.click(byXpath("//button[contains(., 'Kelola Driver')]"))
WebUI.waitForElementVisible(byXpath("//*[contains(text(), 'budi.driver@ac.id')]"), 10)

WebUI.click(byXpath("//button[contains(., 'Metode Pembayaran')]"))
WebUI.waitForElementVisible(byXpath("//*[contains(text(), 'GoPay')]"), 10)

WebUI.closeBrowser()
