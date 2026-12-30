<?php
namespace com\zoho\api\authenticator\store;

use com\zoho\api\authenticator\OAuthToken;
use com\zoho\api\authenticator\Token;
use com\zoho\crm\api\exception\SDKException;
use com\zoho\crm\api\UserSignature;
use com\zoho\crm\api\util\Constants;

use Exception;

/**
 *
 * This class stores the user token details to the MySQL DataBase.
 *
 */
class DBStore implements TokenStore
{
    private $userName = null;
    private $portNumber = null;
    private $password = null;
    private $host = null;
    private $databaseName = null;
    private $tableName = null;
    private $key = null;
    private $certificate = null;
    private $caCertificate = null;
    private $caPath = null;
    private $cipherAlgos = null;

    /**
     * Create an DBStore class instance with the specified parameters.
     * @param string $host A string containing the DataBase host name.
     * @param string $databaseName A String containing the DataBase name.
     * @param string $tableName A String containing the DataBase table name.
     * @param string $userName A String containing the DataBase user name.
     * @param string $password A String containing the DataBase password.
     * @param string $portNumber A String containing the DataBase port number.
     * @param string $key A String containing the path name to the key file.
     * @param string $certificate A String containing the path name to the certificate file.
     * @param string $caCertificate A String containing the path name to the certificate authority file.
     * @param string $caPath A String containing the pathname to a directory that contains trusted SSL CA certificates in PEM format.
     * @param string $cipherAlgos A String containing A list of allowable ciphers to use for SSL encryption.
     */
    private function __construct($host, $databaseName, $tableName, $userName, $password, $portNumber, $key, $certificate, $caCertificate, $caPath, $cipherAlgos)
    {
        $this->host = $host;
        $this->databaseName = $databaseName;
        $this->tableName = $tableName;
        $this->userName = $userName;
        $this->password = $password;
        $this->portNumber = $portNumber;
        $this->key = $key;
        $this->certificate = $certificate;
        $this->caCertificate = $caCertificate;
        $this->caPath = $caPath;
        $this->cipherAlgos = $cipherAlgos;
    }

    public function findToken(Token $token)
    {
        if (!($token instanceof OAuthToken))
        {
            return $token;
        }
        try
        {
            $oauthToken = $token;
            $query = "select * from " . $this->tableName;
            $param = null;
            if ($oauthToken->getUserSignature() != null)
            {
                $name = $oauthToken->getUserSignature()->getName();
                if ($name != null && strlen($name) > 0)
                {
                    $query .= " where user_name = ?";
                    $param = $name;
                }
            }
            elseif ($oauthToken->getAccessToken() != null && $oauthToken->getClientId() == null && $oauthToken->getClientSecret() == null)
            {
                $query .= " where access_token = ?";
                $param = $oauthToken->getAccessToken();
            }
            elseif (($oauthToken->getRefreshToken() != null || $oauthToken->getGrantToken() != null) && $oauthToken->getClientId() != null && $oauthToken->getClientSecret() != null)
            {
                if ($oauthToken->getGrantToken() != null && strlen($oauthToken->getGrantToken()) > 0)
                {
                    $query .= " where grant_token = ?";
                    $param = $oauthToken->getGrantToken();
                }
                elseif ($oauthToken->getRefreshToken() != null && strlen($oauthToken->getRefreshToken()) > 0)
                {
                    $query .= " where refresh_token = ?";
                    $param = $oauthToken->getRefreshToken();
                }
            }
            if ($param === null)
            {
                // Nothing to look the token up by.
                return $token;
            }
            $query .= " limit 1;";
            $connection = null;
            try
            {
                $connection = $this->getMysqlConnection();
                $stmt  = $connection->prepare($query);
                $stmt->bind_param('s', $param);
                $stmt->execute();
                $result = $stmt->get_result();
                if (!$result)
                {
                    return $token;
                }
                if($row = $result->fetch_assoc())
                {
                    $this->setMergeData($oauthToken, $row);
                }
            }
            catch (Exception $e)
            {
                throw new SDKException(Constants::TOKEN_STORE, Constants::GET_TOKEN_DB_ERROR1, null, $e);
            }
            finally
            {
                if ($connection != null)
                {
                    $connection->close();
                }
            }
        }
        catch (Exception $ex)
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::GET_TOKEN_DB_ERROR1, null, $ex);
        }
        return $token;
    }

    public function saveToken(Token $token)
    {
        if (!($token instanceof OAuthToken))
        {
            return;
        }
        $oauthToken = $token;
        $whereColumn = null;
        $param = null;
        if ($oauthToken->getUserSignature() != null)
        {
            $name = $oauthToken->getUserSignature()->getName();
            if ($name != null && strlen($name) > 0)
            {
                $whereColumn = Constants::USER_NAME;
                $param = $name;
            }
        }
        elseif ($oauthToken->getAccessToken() != null && strlen($oauthToken->getAccessToken()) > 0 && $oauthToken->getClientId() == null && $oauthToken->getClientSecret() == null)
        {
            $whereColumn = Constants::ACCESS_TOKEN;
            $param = $oauthToken->getAccessToken();
        }
        elseif ((($oauthToken->getRefreshToken() != null && strlen($oauthToken->getRefreshToken()) > 0) || ($oauthToken->getGrantToken() != null && strlen($oauthToken->getGrantToken()) > 0)) && $oauthToken->getClientId() != null && $oauthToken->getClientSecret() != null)
        {
            if ($oauthToken->getGrantToken() != null && strlen($oauthToken->getGrantToken()) > 0)
            {
                $whereColumn = Constants::GRANT_TOKEN;
                $param = $oauthToken->getGrantToken();
            }
            else if ($oauthToken->getRefreshToken() != null && strlen($oauthToken->getRefreshToken())> 0)
            {
                $whereColumn = Constants::REFRESH_TOKEN;
                $param = $oauthToken->getRefreshToken();
            }
        }
        if ($param === null)
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::SAVE_TOKEN_DB_ERROR . Constants::TOKEN_LOOKUP_KEY_ERROR);
        }
        $values = array();
        $query = $this->buildUpdateQuery($oauthToken, $whereColumn, $values);
        $connection = null;
        try
        {
            $rowaffected = false;
            $connection = $this->getMysqlConnection();
            $stmt  = $connection->prepare($query);
            array_push($values, $param);
            $stmt->bind_param(str_repeat('s', count($values)), ...$values);
            $stmt->execute();
            if ($stmt->affected_rows > 0)
            {
                $rowaffected = true;
            }
            if (!$rowaffected)
            {
                if ($oauthToken->getId() != null || $oauthToken->getUserSignature() != null) 
                {
                    if ($oauthToken->getRefreshToken() == null && $oauthToken->getGrantToken() == null && $oauthToken->getAccessToken() == null) 
                    {
                        throw new SDKException(Constants::TOKEN_STORE, Constants::GET_TOKEN_DB_ERROR1);
                    }
                }
                $isNewId = $oauthToken->getId() == null;
                $id = $isNewId ? strval($this->generateId()) : $oauthToken->getId();
                $insertQuery = "insert into " . $this->tableName . "(id,user_name,client_id,client_secret,refresh_token,access_token,grant_token,expiry_time,redirect_url,api_domain) values(?,?,?,?,?,?,?,?,?,?)";
                if (!$isNewId)
                {
                    // Only a caller-supplied ID may replace its own row; a freshly generated ID must never overwrite one.
                    $insertQuery .= " on duplicate key update user_name=values(user_name),client_id=values(client_id),client_secret=values(client_secret),refresh_token=values(refresh_token),access_token=values(access_token),grant_token=values(grant_token),expiry_time=values(expiry_time),redirect_url=values(redirect_url),api_domain=values(api_domain)";
                }
                try
                {
                    $stmt = mysqli_prepare($connection, $insertQuery . ";");
                    if (!$stmt)
                    {
                        throw new \Exception($connection->error);
                    }
                    $user_name = $oauthToken->getUserSignature() != null ? $oauthToken->getUserSignature()->getName() : null;
                    $clientId = $oauthToken->getClientId();
                    $clientSecret = $oauthToken->getClientSecret();
                    $refreshToken = $oauthToken->getRefreshToken();
                    $accessToken = $oauthToken->getAccessToken();
                    $grantToken = $oauthToken->getGrantToken();
                    $expiresIn = $oauthToken->getExpiresIn();
                    $redirectURL = $oauthToken->getRedirectURL();
                    $apiDomain = $oauthToken->getAPIDomain();
                    $stmt->bind_param('ssssssssss', $id, $user_name, $clientId, $clientSecret, $refreshToken, $accessToken, $grantToken, $expiresIn, $redirectURL, $apiDomain);
                    // Before PHP 8.1, mysqli reports a failed insert only through the return value.
                    if (!$stmt->execute())
                    {
                        throw new \Exception($stmt->error);
                    }
                    // Set the ID only once the row exists: after a failed insert it can belong to another user.
                    $oauthToken->setId($id);
                }
                catch (Exception $ex)
                {
                    throw $ex;
                }
            }
        }
        catch (Exception $e)
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::SAVE_TOKEN_DB_ERROR, null, $e);
        }
        finally
        {
            if ($connection != null)
            {
                $connection->close();
            }
        }
    }

    public function deleteToken($id)
    {
        $connection = null;
        try 
        {
            $connection = $this->getMysqlConnection();
            $query = "delete from " . $this->tableName . " where id = ?";
            $stmt  = $connection->prepare($query);
            $stmt->bind_param('s', $id);
            $stmt->execute();
            if (!$stmt)
            {
                throw new \Exception($connection->error);
            }
        }
        catch (\Exception $ex)
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::DELETE_TOKEN_DB_ERROR, null, $ex);
        }
        finally
        {
            if ($connection != null)
            {
                $connection->close();
            }
        }
    }

    private function getMysqlConnection()
    {
        $tlsRequested = $this->key !== null || $this->certificate !== null || $this->caCertificate !== null || $this->caPath !== null || $this->cipherAlgos !== null;
        $mysqli_con = mysqli_init();
        if ($mysqli_con === false)
        {
            throw new \Exception("Unable to initialize the MySQL connection.");
        }
        try
        {
            // TLS options must be applied before opening the connection.
            if ($tlsRequested)
            {
                if (!$mysqli_con->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, true))
                {
                    throw new \Exception("Unable to enable MySQL TLS certificate verification.");
                }
                if (!$mysqli_con->ssl_set($this->key, $this->certificate, $this->caCertificate, $this->caPath, $this->cipherAlgos))
                {
                    throw new \Exception("Unable to configure MySQL TLS.");
                }
            }
            if (!$mysqli_con->real_connect($this->host, $this->userName, $this->password, $this->databaseName, (int) $this->portNumber, null, $tlsRequested ? MYSQLI_CLIENT_SSL : 0))
            {
                throw new \Exception($mysqli_con->connect_error);
            }
            if ($tlsRequested)
            {
                // Never allow token queries on an unencrypted session, including local sockets.
                $result = $mysqli_con->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'");
                if ($result === false)
                {
                    throw new \Exception("Unable to verify MySQL TLS encryption.");
                }
                $status = $result->fetch_assoc();
                $result->free();
                if (!isset($status['Value']) || $status['Value'] === '')
                {
                    throw new \Exception("MySQL TLS was requested but the connection is not encrypted.");
                }
            }
            return $mysqli_con;
        }
        catch (\Throwable $ex)
        {
            $mysqli_con->close();
            throw $ex;
        }
    }

    public function getTokens()
    {
        $connection = null;
        $tokens = array();
        try
        {
            $connection = $this->getMysqlConnection();
            $query = "select * from " . $this->tableName . ";";
            $result = mysqli_query($connection, $query);
            if ($result)
            {
                while ($row = mysqli_fetch_assoc($result))
                {
                    $class = new \ReflectionClass(OAuthToken::class);
                    $token = $class->newInstanceWithoutConstructor();
                    $this->mergeToken($token, $row);
                    array_push($tokens, $token);
                }
            }
        }
        catch (\Exception $ex)
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::GET_TOKENS_DB_ERROR, null, $ex);
        }
        finally
        {
            if ($connection != null)
            {
                $connection->close();
            }
        }
        return $tokens;
    }

    public function deleteTokens()
    {
        $connection = null;
        try
        {
            $connection = $this->getMysqlConnection();
            $query = "delete from " . $this->tableName . ";";
            mysqli_query($connection, $query);
        }
        catch (\Exception $ex)
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::DELETE_TOKENS_DB_ERROR, null, $ex);
        }
        finally
        {
            if ($connection != null)
            {
                $connection->close();
            }
        }
    }

    public function findTokenById($id)
    {
        $connection = null;
        try
        {
            $connection = $this->getMysqlConnection();
            $class = new \ReflectionClass(OAuthToken::class);
            $oauthToken = $class->newInstanceWithoutConstructor();
            $query = "select * from " . $this->tableName . " where id = ?";
            $stmt  = $connection->prepare($query);
            $stmt->bind_param('s', $id);
            $stmt->execute();
            $result = $stmt->get_result();
            if (!$result)
            {
                throw new SDKException(Constants::TOKEN_STORE, Constants::GET_TOKEN_BY_ID_DB_ERROR);
            }
            if($row = $result->fetch_assoc())
            {
                $this->setMergeData($oauthToken, $row);
                return $oauthToken;
            }
        }
        catch (SDKException $ex)
        {
            throw $ex;
        }
        catch (Exception $ex)
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::GET_TOKEN_BY_ID_DB_ERROR, null, $ex);
        }
        finally
        {
            if ($connection != null)
            {
                $connection->close();
            }
        }
        return null;
    }

    private function mergeToken(OAuthToken $oauthToken, array $row)
    {
        if ($oauthToken->getId() == null)
        {
            $oauthToken->setId($row[Constants::ID]);
        }
        if ($oauthToken->getUserSignature() == null)
        {
            $name = $row[Constants::USER_NAME];
            if ($name != null)
            {
                $oauthToken->setUserSignature(new UserSignature($name));
            }
        }
        if ($oauthToken->getClientId() == null)
        {
            $oauthToken->setClientId($row[Constants::CLIENT_ID]);
        }
        if ($oauthToken->getClientSecret() == null)
        {
            $oauthToken->setClientSecret($row[Constants::CLIENT_SECRET]);
        }
        if ($oauthToken->getRefreshToken() == null)
        {
            $oauthToken->setRefreshToken($row[Constants::REFRESH_TOKEN]);
        }
        if ($oauthToken->getAccessToken() == null)
        {
            $oauthToken->setAccessToken($row[Constants::ACCESS_TOKEN]);
        }
        if ($oauthToken->getGrantToken() == null)
        {
            $oauthToken->setGrantToken($row[Constants::GRANT_TOKEN]);
        }
        if ($oauthToken->getExpiresIn() == null)
        {
            $expiresIn = $row[Constants::EXPIRY_TIME];
            if ($expiresIn != null)
            {
                $oauthToken->setExpiresIn(strval($expiresIn));
            }
        }
        if ($oauthToken->getRedirectURL() == null)
        {
            $oauthToken->setRedirectURL($row[Constants::REDIRECT_URL]);
        }
        if ($oauthToken->getAPIDomain() == null)
        {
            $oauthToken->setAPIDomain($row[Constants::API_DOMAIN]);
        }
    }
    private function setMergeData(OAuthToken $oauthToken, array $row)
    {
        if ($row)
        {
            $this->mergeToken($oauthToken, $row);
        }
    }

    /**
     * Builds a fully parameterised UPDATE statement. Column names only come from the
     * fixed allowlist below; every value (SET and WHERE) is bound as a parameter.
     * The SET values are appended to $values; the caller appends the WHERE value.
     */
    private function buildUpdateQuery(OAuthToken $oauthToken, $whereColumn, array &$values)
    {
        $name = $oauthToken->getUserSignature() != null ? $oauthToken->getUserSignature()->getName() : null;
        $columns = array(
            Constants::USER_NAME => ($name != null && strlen($name) > 0) ? $name : null,
            Constants::CLIENT_ID => $oauthToken->getClientId(),
            Constants::CLIENT_SECRET => $oauthToken->getClientSecret(),
            Constants::REFRESH_TOKEN => $oauthToken->getRefreshToken(),
            Constants::ACCESS_TOKEN => $oauthToken->getAccessToken(),
            Constants::GRANT_TOKEN => $oauthToken->getGrantToken(),
            Constants::EXPIRY_TIME => $oauthToken->getExpiresIn(),
            Constants::REDIRECT_URL => $oauthToken->getRedirectURL(),
            Constants::API_DOMAIN => $oauthToken->getAPIDomain()
        );
        if (!array_key_exists($whereColumn, $columns))
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::SAVE_TOKEN_DB_ERROR . Constants::TOKEN_LOOKUP_KEY_ERROR);
        }
        $assignments = array();
        foreach ($columns as $column => $value)
        {
            if ($value != null)
            {
                array_push($assignments, $column . " = ?");
                array_push($values, strval($value));
            }
        }
        if (count($assignments) == 0)
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::SAVE_TOKEN_DB_ERROR . Constants::TOKEN_LOOKUP_KEY_ERROR);
        }
        return implode(" ", array("update", $this->tableName, "set", implode(", ", $assignments), "where", $whereColumn, "= ? limit 1"));
    }

    private function generateId()
    {
        $connection = null;
        try
        {
            $connection = $this->getMysqlConnection();
            // id is a varchar column: compare numerically, otherwise "9" > "10" and IDs get reused.
            $query = "select coalesce(max(cast(id as unsigned)), 0) as id from " . $this->tableName . ";";
            $result = mysqli_query($connection, $query);
            if (!$result)
            {
                throw new \Exception($connection->error);
            }
            return (int) $this->getMax($result) + 1;
        }
        catch (Exception $ex)
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::GENERATE_TOKEN_ID_ERROR, null, $ex);
        }
        finally
        {
            if ($connection != null)
            {
                $connection->close();
            }
        }
    }
    public function getMax(\mysqli_result $result)
    {
        $max = 0;
        if($result)
        {
            while($row = mysqli_fetch_assoc($result))
            {
                $max = $row[Constants::ID];
            }
        }
        return $max;
    }
}
?>