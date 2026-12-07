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
WebUI.setText(byCss('#welcome-email'), GlobalVariable.driverEmail)
WebUI.setText(byCss('#welcome-password'), GlobalVariable.demoPassword)
WebUI.click(byCss('form.welcome-login-form button[type="submit"]'))

WebUI.waitForElementVisible(byXpath("//*[contains(text(), 'Saldo Dompet')]"), 15)
WebUI.verifyElementPresent(byXpath("//*[contains(text(), 'Station sekitar')]"), 10)

// Logout via tombol Keluar
WebUI.click(byXpath("//button[contains(., 'Keluar')]"))
WebUI.waitForElementVisible(byCss('#welcome-email'), 10)
WebUI.closeBrowser()
