package internal

import com.kms.katalon.core.configuration.RunConfiguration
import com.kms.katalon.core.main.TestCaseMain


/**
 * This class is generated automatically by Katalon Studio and should not be modified or deleted.
 */
public class GlobalVariable {
     
    /**
     * <p>Profile default : URL Frontend Docker</p>
     */
    public static Object baseUrl
     
    /**
     * <p>Profile default : URL Backend API Docker</p>
     */
    public static Object apiUrl
     
    /**
     * <p>Profile default : Akun Simulasi Driver</p>
     */
    public static Object driverEmail
     
    /**
     * <p>Profile default : Akun Simulasi Operator</p>
     */
    public static Object operatorEmail
     
    /**
     * <p>Profile default : Akun Simulasi Admin</p>
     */
    public static Object adminEmail
     
    /**
     * <p>Profile default : Password Demo Docker</p>
     */
    public static Object demoPassword
     

    static {
        try {
            def selectedVariables = TestCaseMain.getGlobalVariables('default')
			selectedVariables += TestCaseMain.getGlobalVariables(RunConfiguration.getExecutionProfile())
    
            baseUrl = selectedVariables['baseUrl']
            apiUrl = selectedVariables['apiUrl']
            driverEmail = selectedVariables['driverEmail']
            operatorEmail = selectedVariables['operatorEmail']
            adminEmail = selectedVariables['adminEmail']
            demoPassword = selectedVariables['demoPassword']
            
        } catch (Exception e) {
            TestCaseMain.logGlobalVariableError(e)
        }
    }
}
