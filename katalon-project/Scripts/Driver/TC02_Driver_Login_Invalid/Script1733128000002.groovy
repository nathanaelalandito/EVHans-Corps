import com.kms.katalon.core.testobject.ConditionType
import com.kms.katalon.core.testobject.TestObject
import com.kms.katalon.core.webui.keyword.WebUiBuiltInKeywords as WebUI
import internal.GlobalVariable as GlobalVariable

def byCss(String css) {
    TestObject to = new TestObject(css)
    to.addProperty('css', ConditionType.EQUALS, css)
    return to
}

WebUI.openBrowser('')
WebUI.maximizeWindow()
WebUI.navigateToUrl(GlobalVariable.baseUrl)

WebUI.waitForElementVisible(byCss('#welcome-email'), 10)
WebUI.setText(byCss('#welcome-email'), GlobalVariable.driverEmail)
WebUI.setText(byCss('#welcome-password'), 'PasswordSalah999')
WebUI.click(byCss('form.welcome-login-form button[type="submit"]'))

WebUI.waitForElementVisible(byCss('.welcome-alert'), 10)
WebUI.verifyElementText(byCss('.welcome-alert'), 'Email atau password salah.')
WebUI.verifyElementPresent(byCss('#welcome-email'), 5)
WebUI.closeBrowser()
