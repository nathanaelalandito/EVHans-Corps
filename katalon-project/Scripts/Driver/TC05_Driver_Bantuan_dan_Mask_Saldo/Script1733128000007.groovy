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

// Toggle sembunyikan saldo (ikon mata)
WebUI.waitForElementVisible(byCss('button[aria-label="Sembunyikan saldo"]'), 15)
WebUI.click(byCss('button[aria-label="Sembunyikan saldo"]'))
WebUI.waitForElementVisible(byXpath("//*[contains(text(), 'Rp ••••••')]"), 5)
WebUI.click(byCss('button[aria-label="Tampilkan saldo"]'))

// Buka halaman Bantuan & uji pencarian FAQ
WebUI.click(byXpath("//button[contains(., 'Bantuan')]"))
WebUI.waitForElementVisible(byXpath("//*[contains(text(), 'Pertanyaan Umum')]"), 10)
WebUI.setText(byCss('input[placeholder*="Cari pertanyaan"]'), 'tidak ada pertanyaan xyz')
WebUI.waitForElementVisible(byXpath("//*[contains(text(), 'Pertanyaan tidak ditemukan')]"), 5)

WebUI.closeBrowser()
