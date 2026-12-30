<?php
namespace com\zoho\api\authenticator\store;

use com\zoho\api\authenticator\OAuthToken;
use com\zoho\api\authenticator\Token;
use com\zoho\crm\api\exception\SDKException;
use com\zoho\crm\api\UserSignature;
use com\zoho\crm\api\util\Constants;

use Exception;

/**
 * This class stores the user token details to the file.
 */
class FileStore implements TokenStore
{
    private $filePath = null;

    private $headers = array(Constants::ID, Constants::USER_NAME, Constants::CLIENT_ID, Constants::CLIENT_SECRET, Constants::REFRESH_TOKEN, Constants::ACCESS_TOKEN, Constants::GRANT_TOKEN, Constants::EXPIRY_TIME, Constants::REDIRECT_URL, Constants::API_DOMAIN);

    /**
     * Creates an FileStore class instance with the specified parameters.
     * @param string $filePath A string containing the absolute file path to store tokens.
     */
    public function __construct($filePath)
    {
        $this->filePath = trim($filePath);
        $handle = $this->lockFile('c+', LOCK_EX);
        try
        {
            $csvReader = $this->readLines($handle);
            if (trim(implode('', $csvReader)) === '')
            {
                $this->writeFile($handle, implode(",", $this->headers));
            }
            elseif (sizeof($this->parseRow($csvReader[0])) == 9)
            {
                $allContents = [];
                $allContents[0] = implode(",", $this->headers) . "\n";
                for($index = 1; $index < sizeof($csvReader); $index++)
                {
                    $nextRecord = $this->parseRow($csvReader[$index]);
                    array_push($nextRecord, null);
                    $allContents[$index] = $this->formatRow($nextRecord) . "\n";
                }
                $last = $allContents[sizeof($allContents) - 1];
                $lastNewlinePosition = strrpos($last, "\n");
                if ($lastNewlinePosition !== false) 
                {
                    $last = substr_replace($last, '', $lastNewlinePosition, 1);
                }
                $allContents[sizeof($allContents) - 1] = $last;
                $this->writeFile($handle, implode('', $allContents));
            }
        }
        finally
        {
            fclose($handle);
        }
    }

    public function findToken(Token $token)
    {
        if (!($token instanceof OAuthToken))
        {
            return $token;
        }
        try
        {
            $csvReader = $this->readFile();
            $oauthToken = $token;
            $isRowPresent = false;
            for($index = 1; $index < sizeof($csvReader); $index++)
            {
                $allContents = $csvReader[$index];
                $nextRecord = $this->parseRow($allContents);
                if (sizeof($nextRecord) > 1)
                {
                    $isRowPresent = $this->checkCondition($oauthToken, $nextRecord);
                    if ($isRowPresent)
                    {
                        $this->setMergeData($oauthToken, $nextRecord);
                        return $oauthToken;
                    }
                }
            }
            if(!$isRowPresent)
            {
                return $token;
            }
        }
        catch (\Exception $ex)
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::GET_TOKEN_FILE_ERROR, null, $ex);
        }
        return $token;
    }

    public function saveToken(Token $token)
    {
        if (!($token instanceof OAuthToken))
        {
            return;
        }
        $handle = null;
        try 
        {
            $oauthToken = $token;
            // Reject line breaks before touching the file or the token.
            $this->formatRow($this->setToken($oauthToken));
            // Held until the new content is written, so no other process can take the same ID or drop this row.
            $handle = $this->lockFile('c+', LOCK_EX);
            $allContents = array_values(array_filter($this->readLines($handle), 'strlen'));
            if (empty($allContents))
            {
                $allContents[] = implode(",", $this->headers);
            }
            $newID = null;
            $isRowPresent = false;
            for ($index = 1; $index < sizeof($allContents); $index++)
            {
                $nextRecord = $this->parseRow($allContents[$index]);
                if (sizeof($nextRecord) > 1) 
                {
                    if ($oauthToken->getId() != null) 
                    {
                        $id = $this->getData($nextRecord[0]);
                        if ($id != null && $oauthToken->getId() != null && $id == $oauthToken->getId()) 
                        {
                            $isRowPresent = true;
                        }
                    }
                    else
                    {
                        $isRowPresent = $this->checkCondition($oauthToken, $nextRecord);
                    }
                    if ($isRowPresent) 
                    {
                        $this->setMergeData($oauthToken, $nextRecord);
                        array_splice($allContents, $index, 1, $this->formatRow($this->setToken($oauthToken)));
                        break;
                    }
                }
                else 
                {
                    unset($allContents[$index]);
                }
            }
            if (!$isRowPresent) 
            {
                if ($oauthToken->getId() != null || $oauthToken->getUserSignature() != null) 
                {
                    if ($oauthToken->getRefreshToken() == null && $oauthToken->getGrantToken() == null && $oauthToken->getAccessToken() == null) 
                    {
                        throw new SDKException(Constants::TOKEN_STORE, Constants::GET_TOKEN_FILE_ERROR1);
                    }
                }
                $row = $this->setToken($oauthToken);
                if ($oauthToken->getId() == null) 
                {
                    $newID = $this->generateId($allContents);
                    $row[0] = $newID;
                }
                array_push($allContents, $this->formatRow($row));
            }
            $this->writeFile($handle, implode(PHP_EOL, $allContents));
            // Only a stored ID goes on the token; an unwritten one can be given to another user.
            if ($newID !== null)
            {
                $oauthToken->setId($newID);
            }
        }
        catch (SDKException $ex)
        {
            throw $ex;
        }
        catch (\Exception $ex)
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::SAVE_TOKEN_FILE_ERROR, null, $ex);
        }
        finally
        {
            if ($handle !== null)
            {
                fclose($handle);
            }
        }
        return $token;
    }

    public function deleteToken($id)
    {
        $handle = null;
        try 
        {
            $handle = $this->lockFile('c+', LOCK_EX);
            $csvReader = $this->readLines($handle);
            $isRowPresent = false;
            for ($index = 1; $index < sizeof($csvReader); $index++) 
            {
                $nextRecord = $this->parseRow($csvReader[$index]);
                if (sizeof($nextRecord) > 1) 
                {
                    $recordId = $this->getData($nextRecord[0]);
                    if ($recordId != null && $recordId == $id) 
                    {
                        $isRowPresent = true;
                        unset($csvReader[$index]);
                    }
                }
            }
            if ($isRowPresent) 
            {
                $this->writeFile($handle, implode("\n", $csvReader));
            } 
            else 
            {
                throw new SDKException(Constants::TOKEN_STORE, Constants::GET_TOKEN_BY_ID_FILE_ERROR);
            }
        } 
        catch (SDKException $e) 
        {
            throw $e;
        } 
        catch (Exception $ex)
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::DELETE_TOKEN_FILE_ERROR, $ex);
        }
        finally
        {
            if ($handle !== null)
            {
                fclose($handle);
            }
        }
    }

    public function getTokens()
    {
        $tokens = array();
        try
        {
            $allContents = $this->readFile();
            for ($index = 1; $index < sizeof($allContents); $index++)
            {
                $nextRecord = $this->parseRow($allContents[$index]);
                if(sizeof($nextRecord) > 1)
                {
                    $class = new \ReflectionClass(OAuthToken::class);
                    $token = $class->newInstanceWithoutConstructor();
                    $this->setMergeData($token, $nextRecord);
                    array_push($tokens, $token);
                }
            }
        }
        catch (\Exception $ex)
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::GET_TOKENS_FILE_ERROR, null, $ex);
        }
        return $tokens;
    }

    public function deleteTokens()
    {
        try
        {
            $handle = $this->lockFile('c+', LOCK_EX);
            try
            {
                $this->writeFile($handle, implode(",", $this->headers));
            }
            finally
            {
                fclose($handle);
            }
        }
        catch(\Exception $ex)
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::DELETE_TOKENS_FILE_ERROR, null, $ex);
        }
    }

    public function findTokenById($id)
    {
        try 
        {
            $csvReader = $this->readFile();
            $class = new \ReflectionClass(OAuthToken::class);
            $oauthToken = $class->newInstanceWithoutConstructor();
            $isRowPresent = false;
            for ($index = 1; $index < sizeof($csvReader); $index++) 
            {
                $nextRecord = $this->parseRow($csvReader[$index]);
                if (sizeof($nextRecord) > 1 && $nextRecord[0] == $id) 
                {
                    $isRowPresent = true;
                    $this->setMergeData($oauthToken, $nextRecord);
                    return $oauthToken;
                }
            }
            if (!$isRowPresent) 
            {
                throw new SDKException(Constants::TOKEN_STORE, Constants::GET_TOKEN_BY_ID_FILE_ERROR);
            }
        }
        catch (SDKException $ex)
        {
            throw $ex;
        }
        catch (Exception $e)
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::GET_TOKEN_BY_ID_FILE_ERROR, $e);
        }
    }

    /**
     * Opens the token file and waits for the lock. Closing the handle releases it.
     * @throws SDKException
     */
    private function lockFile($mode, $lock)
    {
        $handle = fopen($this->filePath, $mode);
        if ($handle === false || !flock($handle, $lock))
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::TOKEN_FILE_ACCESS_ERROR);
        }
        return $handle;
    }

    private function readLines($handle)
    {
        $lines = preg_split('/\r?\n/', stream_get_contents($handle));
        if (end($lines) === '')
        {
            array_pop($lines);
        }
        return $lines;
    }

    // A shared lock keeps readers from seeing a half-written file.
    private function readFile()
    {
        $handle = $this->lockFile('r', LOCK_SH);
        try
        {
            return $this->readLines($handle);
        }
        finally
        {
            fclose($handle);
        }
    }

    /**
     * Replaces the content through the locked handle.
     * @throws SDKException
     */
    private function writeFile($handle, $contents)
    {
        if (!rewind($handle) || !ftruncate($handle, 0) || fwrite($handle, $contents) !== strlen($contents) || !fflush($handle))
        {
            throw new SDKException(Constants::TOKEN_STORE, Constants::TOKEN_FILE_ACCESS_ERROR);
        }
    }

    private function checkCondition(OAuthToken $oauthToken, array $nextRecord)
    {
        $isRowPresent = false;
        if ($oauthToken->getUserSignature() != null)
        {
            $name = $oauthToken->getUserSignature()->getName();
            $userName = $this->getData($nextRecord[1]);
            if ($name != null && strlen($name) > 0 && $userName != null && strlen($userName) > 0 && $name == $userName)
            {
                $isRowPresent = true;
            }
        }
        elseif ($oauthToken->getAccessToken() != null && $oauthToken->getClientId() == null && $oauthToken->getClientSecret() == null)
        {
            $accessToken = $this->getData($nextRecord[5]);
            if($accessToken != null && strlen($accessToken) > 0 && strlen($oauthToken->getAccessToken()) > 0 && $oauthToken->getAccessToken() == $accessToken)
            {
                $isRowPresent = true;
            }
        }
        elseif (($oauthToken->getRefreshToken() != null || $oauthToken->getGrantToken() != null) && $oauthToken->getClientId() != null && $oauthToken->getClientSecret() != null)
        {
            $grantToken = $this->getData($nextRecord[6]);
            $refreshToken = $this->getData($nextRecord[4]);
            if ($grantToken != null && strlen($grantToken) > 0 && $oauthToken->getGrantToken() != null && $oauthToken->getGrantToken() == $grantToken)
            {
                $isRowPresent = true;
            }
            elseif ($refreshToken != null && strlen($refreshToken) > 0 && $oauthToken->getRefreshToken() != null && $oauthToken->getRefreshToken() == $refreshToken)
            {
                $isRowPresent = true;
            }
        }
        return $isRowPresent;
    }

    private function getData(String $value)
    {
        return ($value != null && !empty($value) && strlen($value) > 0) ? $value : null;
    }

    /**
     * @throws SDKException
     */
    private function setMergeData(OAuthToken $oauthToken, array $nextRecord)
    {
        if ($oauthToken->getId() == null)
        {
            $oauthToken->setId( $this->getData($nextRecord[0]));
        }
        if ($oauthToken->getUserSignature() == null)
        {
            $name = $this->getData($nextRecord[1]);
			if ($name != null)
            {
                $oauthToken->setUserSignature(new UserSignature($name));
            }
		}
        if ($oauthToken->getClientId() == null)
        {
            $oauthToken->setClientId($this->getData($nextRecord[2]));
        }
        if ($oauthToken->getClientSecret() == null)
        {
            $oauthToken->setClientSecret($this->getData($nextRecord[3]));
        }
        if ($oauthToken->getRefreshToken() == null)
        {
            $oauthToken->setRefreshToken($this->getData($nextRecord[4]));
        }
        if ($oauthToken->getAccessToken() == null)
        {
            $oauthToken->setAccessToken($this->getData($nextRecord[5]));
        }
        if ($oauthToken->getGrantToken() == null)
        {
            $oauthToken->setGrantToken($this->getData($nextRecord[6]));
        }
        if ($oauthToken->getExpiresIn() == null)
        {
            $expiresIn = $this->getData($nextRecord[7]);
			if ($expiresIn != null)
            {
                $oauthToken->setExpiresIn(StrVal($expiresIn));
            }
		}
        if ($oauthToken->getRedirectURL() == null)
        {
            $oauthToken->setRedirectURL($this->getData($nextRecord[8]));
        }
        if ($oauthToken->getAPIDomain() == null)
		{
            $oauthToken->setAPIDomain($this->getData($nextRecord[9]));
		}
    }

    private function setToken(OAuthToken $oauthToken)
    {
        $data = array();
        $data[0] = $oauthToken->getId();
        $data[1] = $oauthToken->getUserSignature() != null ? $oauthToken->getUserSignature()->getName() : null;
        $data[2] = $oauthToken->getClientId();
        $data[3] = $oauthToken->getClientSecret();
        $data[4] = $oauthToken->getRefreshToken();
        $data[5] = $oauthToken->getAccessToken();
        $data[6] = $oauthToken->getGrantToken();
        $data[7] = $oauthToken->getExpiresIn();
        $data[8] = $oauthToken->getRedirectURL();
        $data[9] = $oauthToken->getAPIDomain();
        return $data;

    }

    /**
     * Builds one CSV row. Fields containing a comma or quote are quoted
     * (quotes doubled). Line breaks are rejected, since they would start a
     * new row in the file.
     * @throws SDKException
     */
    private function formatRow(array $fields)
    {
        $cells = array();
        foreach ($fields as $field)
        {
            $value = $field === null ? '' : (string) $field;
            if (strpbrk($value, "\r\n") !== false)
            {
                throw new SDKException(Constants::TOKEN_STORE, Constants::LINE_BREAK_IN_TOKEN_FIELD_ERROR);
            }
            if (strpbrk($value, ",\"") !== false)
            {
                $value = '"' . str_replace('"', '""', $value) . '"';
            }
            $cells[] = $value;
        }
        return implode(",", $cells);
    }

    /**
     * Parses one row written by formatRow(). A doubled quote inside a quoted
     * field is a literal quote; backslashes have no special meaning.
     */
    private function parseRow($line)
    {
        $line = rtrim((string) $line, "\r");
        $fields = array();
        $field = '';
        $inQuotes = false;
        $length = strlen($line);
        for ($i = 0; $i < $length; $i++)
        {
            $char = $line[$i];
            if ($inQuotes)
            {
                if ($char !== '"')
                {
                    $field .= $char;
                }
                elseif ($i + 1 < $length && $line[$i + 1] === '"')
                {
                    $field .= '"';
                    $i++;
                }
                else
                {
                    $inQuotes = false;
                }
            }
            elseif ($char === '"')
            {
                $inQuotes = true;
            }
            elseif ($char === ',')
            {
                $fields[] = $field;
                $field = '';
            }
            else
            {
                $field .= $char;
            }
        }
        $fields[] = $field;
        return $fields;
    }

    private function generateId($allContents)
    {
        $maxValue = 0;
        if (sizeof($allContents) > 1)
        {
            for ($index = 1; $index < sizeof($allContents); $index++)
            {
                $nextRecord = $this->parseRow($allContents[$index]);
                if(sizeof($nextRecord) > 1 && $nextRecord[0] != null && mb_strlen($nextRecord[0] ?? '', 'utf-8'))
                {
                    if ($maxValue < intval( $nextRecord[0]))
                    {
                        $maxValue = intval($nextRecord[0]);
                    }
                }
            }
        }
        return strval($maxValue + 1);
    }
}