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

WebUI.waitForElementVisible(byCss('.home-cta-map'), 15)
WebUI.click(byCss('.home-cta-map'))

// Cari station De Britto
WebUI.waitForElementVisible(byCss('input[type="search"], input[placeholder*="Cari"]'), 10)
WebUI.setText(byCss('input[placeholder*="Cari"], input[type="search"]'), 'De Britto')
WebUI.waitForElementVisible(byXpath("//*[contains(text(), 'De Britto')]"), 10)

// Buka detail station
WebUI.click(byXpath("//button[contains(., 'Detail') or contains(., 'Lihat')]"))
WebUI.waitForElementVisible(byXpath("//*[contains(text(), 'kWh') or contains(text(), 'Parkir')]"), 10)

WebUI.closeBrowser()
