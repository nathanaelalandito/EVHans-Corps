import com.kms.katalon.core.testobject.ConditionType as ConditionType
import com.kms.katalon.core.testobject.TestObject as TestObject
import com.kms.katalon.core.webui.keyword.WebUiBuiltInKeywords as WebUI
import internal.GlobalVariable as GlobalVariable

String uniquePlate = ('B ' + (1000 + (System.currentTimeMillis() % 8999))) + ' KT'

WebUI.openBrowser('')

WebUI.maximizeWindow()

WebUI.navigateToUrl(GlobalVariable.baseUrl)

WebUI.waitForElementVisible(byCss('#welcome-email'), 10)

WebUI.setText(byCss('#welcome-email'), GlobalVariable.driverEmail)

WebUI.setText(byCss('#welcome-password'), GlobalVariable.demoPassword)

WebUI.click(byCss('form.welcome-login-form button[type="submit"]'))

WebUI.waitForElementVisible(byCss('.home-vehicle-add-link'), 15)

WebUI.click(byCss('.home-vehicle-add-link'))

WebUI.waitForElementVisible(byXpath('//h1[contains(., \'Kelola Kendaraan\')]'), 10)

WebUI.click(byXpath('//button[contains(., \'Tambah Kendaraan\')]'))

WebUI.waitForElementVisible(byCss('input[placeholder="Hyundai"]'), 10)

WebUI.setText(byCss('input[placeholder="Hyundai"]'), 'Wuling')

WebUI.setText(byCss('input[placeholder="Ioniq 5"]'), 'Air EV')

WebUI.setText(byCss('input[placeholder="B 1234 EV"]'), "AB 1915 CX")

WebUI.click(byCss('button.kk-btn-primary[type="submit"]'))

WebUI.waitForElementVisible(byXpath('//*[contains(text(), \'Wuling Air EV\')]'), 10)

// Hapus kendaraan uji agar data tetap bersih
WebUI.click(byCss('button[aria-label="Hapus Wuling Air EV"]'))

WebUI.waitForElementVisible(byCss('button.kk-btn-danger'), 10)

WebUI.click(byCss('button.kk-btn-danger'))

WebUI.waitForElementVisible(byXpath('//*[contains(text(), \'Kendaraan berhasil dihapus\')]'), 10)

WebUI.closeBrowser()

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

